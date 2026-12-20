<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\DeviceToken;
use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

/**
 * Centralises every operation on the refresh-token table.
 *
 * Why a service?
 *  - Token rotation is conceptually atomic ("mark old used, mint new, return both")
 *    and must be guarded against double-use races — so we want one place that
 *    owns the DB transaction + Redis lock.
 *  - Reuse: register, login, and refresh all need to mint pairs.
 *  - Testability: controllers stay thin and easy to mock.
 *
 * A session is one access token plus the refresh token minted with it. The
 * push devices a session registered (device_tokens.refresh_token_id) follow
 * it: rotation moves them to the new refresh token, and every path here that
 * ends a session drops them too, so a signed-out device stops receiving
 * pushes.
 */
class RefreshTokenService
{
    public function __construct(
        private readonly RefreshTokenHasher $hasher,
        private readonly RotatedTokenWindow $window,
        private readonly TrustedDeviceService $trustedDevices,
    ) {}

    /**
     * Issue a brand-new access+refresh token pair for the given user.
     * Used by register and login. Does NOT rotate anything; just mints.
     *
     * The optional $ip / $deviceLabel parameters get persisted onto the
     * matching personal_access_tokens row so the GET /account/sessions
     * endpoint can render a useful "this is your Chrome / 1.2.3.4" line
     * per session.
     */
    public function issue(User $user, ?string $deviceFingerprint = null, ?string $ip = null, ?string $deviceLabel = null, ?string $trustedDeviceId = null): TokenPair
    {
        return $this->mint($user, $deviceFingerprint, $ip, $deviceLabel, $trustedDeviceId)[0];
    }

    /**
     * @return array{0: TokenPair, 1: RefreshToken}
     */
    private function mint(User $user, ?string $deviceFingerprint, ?string $ip, ?string $deviceLabel, ?string $trustedDeviceId = null): array
    {
        $accessTtlMinutes = (int) config('qbazaar.auth.access_token_ttl_minutes', 15);
        $refreshTtlDays = (int) config('qbazaar.auth.refresh_token_ttl_days', 30);

        $newAccessToken = $user->createToken(
            name: 'api',
            abilities: ['*'],
            expiresAt: Carbon::now()->addMinutes($accessTtlMinutes),
        );

        if ($ip !== null || $deviceLabel !== null) {
            $newAccessToken->accessToken->forceFill(array_filter([
                'ip_address' => $ip,
                'device_label' => $deviceLabel,
            ], fn ($v) => $v !== null))->save();
        }

        $accessToken = $newAccessToken->plainTextToken;

        // HasUlids::newUniqueId() returns lowercase ULIDs — match that convention
        // so any subsequent lookup-by-id (in findCandidate) stays consistent.
        $rowId = strtolower((string) Str::ulid());
        $rawRefresh = $this->generateRawRefreshToken($rowId);

        // We assign the id explicitly (instead of letting HasUlids mint one)
        // so the raw token can embed the row id. `id` isn't in $fillable on
        // purpose, so we use a model instance + forceFill instead of ::create.
        $token = new RefreshToken;
        $token->id = $rowId;
        $token->forceFill([
            'user_id' => $user->id,
            'personal_access_token_id' => $newAccessToken->accessToken->getKey(),
            'token_hash' => $this->hasher->hash($rawRefresh),
            'device_fingerprint' => $deviceFingerprint,
            'trusted_device_id' => $trustedDeviceId,
            'expires_at' => Carbon::now()->addDays($refreshTtlDays),
        ])->save();

        $pair = new TokenPair(
            accessToken: $accessToken,
            refreshToken: $rawRefresh,
            expiresIn: $accessTtlMinutes * 60,
        );

        return [$pair, $token];
    }

    /**
     * Rotate a presented refresh token.
     *
     * Algorithm:
     *  1. Look the row up by the ULID embedded in the token and verify its hash.
     *  2. Take a short Redis lock keyed on the matched row to serialise
     *     concurrent refreshes from the same client. A held lock is waited
     *     for briefly; if it stays held the caller gets a retryable error.
     *  3. In a DB transaction:
     *      - If the matched row is already `used_at` set, the same client may
     *        get the pair its first request produced for a few seconds
     *        (RotatedTokenWindow). Anything else is a REPLAY: burn every
     *        refresh token for that user and abort.
     *      - If expired → abort with AUTH_TOKEN_EXPIRED.
     *      - If the owner can no longer sign in → abort with AUTH_002.
     *      - Otherwise mark it used, retire its access token and mint a new pair.
     *
     * Throws DomainException with the right ErrorCode on every failure so the
     * global exception handler in bootstrap/app.php shapes the response.
     *
     * @return array{user: User, tokens: TokenPair}
     */
    public function rotate(string $presentedRaw, ?string $deviceFingerprint = null, ?string $ip = null, ?string $deviceLabel = null): array
    {
        $candidate = $this->findCandidate($presentedRaw);

        if ($candidate === null) {
            $this->fail(ErrorCode::AUTH_TOKEN_INVALID);
        }

        $lock = Cache::lock('refresh:' . $candidate->id, 5);
        $this->acquire($lock);

        try {
            // The token may have been rotated while this request waited.
            $candidate = RefreshToken::query()->find($candidate->id);

            if ($candidate === null) {
                $this->fail(ErrorCode::AUTH_TOKEN_INVALID);
            }

            // We split the "burn the family" path out of the transaction so the
            // bulk update can commit even when we then throw AUTH_TOKEN_INVALID
            // to the client. A rolled-back replay-detection would leave the
            // tokens live, defeating the whole point.
            [$replay, $expired, $userId] = $this->inspectCandidate($candidate);

            if ($replay) {
                return $this->answerUsedToken($candidate, $userId, $deviceFingerprint);
            }

            if ($expired) {
                $this->fail(ErrorCode::AUTH_TOKEN_EXPIRED);
            }

            /** @var User $user */
            $user = $candidate->user()->firstOrFail();

            if (! $user->status->canLogin()) {
                $this->fail(ErrorCode::AUTH_ACCOUNT_SUSPENDED);
            }

            return $this->rotateLive($candidate, $user, $deviceFingerprint, $ip, $deviceLabel);
        } finally {
            $lock->release();
        }
    }

    /**
     * Waits briefly for a rotation of the same token that is already running.
     * Failing at once would answer the second of two overlapping refreshes
     * with an error the client reads as "signed out".
     */
    private function acquire(Lock $lock): void
    {
        try {
            $lock->block((int) config('qbazaar.auth.refresh_lock_wait_seconds', 3));
        } catch (LockTimeoutException) {
            $this->fail(ErrorCode::AUTH_RATE_LIMITED, ['retry_after' => 1]);
        }
    }

    /**
     * @return array{user: User, tokens: TokenPair}
     */
    private function answerUsedToken(RefreshToken $used, string $userId, ?string $deviceFingerprint): array
    {
        $pair = $this->window->recall($used, $deviceFingerprint);

        if ($pair === null) {
            $this->burnEverySessionOf($userId);

            $this->fail(ErrorCode::AUTH_TOKEN_INVALID);
        }

        $user = $used->user()->first();

        if ($user === null || ! $user->status->canLogin()) {
            $this->fail(ErrorCode::AUTH_TOKEN_INVALID);
        }

        return ['user' => $user, 'tokens' => $pair];
    }

    /**
     * @return array{user: User, tokens: TokenPair}
     */
    private function rotateLive(RefreshToken $candidate, User $user, ?string $deviceFingerprint, ?string $ip, ?string $deviceLabel): array
    {
        /** @var array{0: TokenPair, 1: string}|null $rotated */
        $rotated = DB::transaction(function () use ($candidate, $user, $deviceFingerprint, $ip, $deviceLabel): ?array {
            /** @var RefreshToken $fresh */
            $fresh = RefreshToken::query()->lockForUpdate()->findOrFail($candidate->id);

            // Re-check inside the lock to defeat concurrent rotations of
            // the same token. The branches above ran outside the lock so
            // we need to re-verify before mutating.
            if ($fresh->isUsed()) {
                return null;
            }

            if ($fresh->isExpired()) {
                $this->fail(ErrorCode::AUTH_TOKEN_INVALID);
            }

            $fresh->forceFill(['used_at' => Carbon::now()])->save();

            // The session moves to the new access token. Leaving the old one
            // alive would list the device twice, and revoking that stale row
            // would not reach the refresh token that keeps the device in.
            PersonalAccessToken::query()->whereKey($fresh->personal_access_token_id)->delete();

            [$tokens, $next] = $this->mint($user, $deviceFingerprint, $ip, $deviceLabel, $fresh->trusted_device_id);

            // The devices this session registered keep receiving pushes.
            DeviceToken::query()
                ->where('refresh_token_id', $fresh->id)
                ->update(['refresh_token_id' => $next->id]);

            return [$tokens, $next->id];
        });

        // Someone else rotated it after our check: it is a used token like any
        // other, so the window decides instead of a bare 401 the web would
        // read as "signed out".
        if ($rotated === null) {
            return $this->answerUsedToken($candidate, (string) $user->id, $deviceFingerprint);
        }

        [$tokens, $nextId] = $rotated;

        if ($candidate->trusted_device_id !== null) {
            $this->trustedDevices->touch($candidate->trusted_device_id);
        }

        $this->rememberRotation($candidate->id, $nextId, $tokens);

        return ['user' => $user, 'tokens' => $tokens];
    }

    // A failed cache write must not turn a finished rotation into a 500: the
    // client would retry with a token that is already used.
    private function rememberRotation(string $usedId, string $nextId, TokenPair $tokens): void
    {
        try {
            $this->window->remember($usedId, $nextId, $tokens);
        } catch (Throwable $e) {
            Log::warning('Refresh reuse window not stored', ['exception' => $e::class]);
        }
    }

    /**
     * Cheap, read-only inspection of a refresh-token row so we can decide
     * whether we're in the happy path, the replay path, or the expired path
     * before we open the rotation transaction.
     *
     * @return array{0: bool, 1: bool, 2: string} [replay, expired, userId]
     */
    private function inspectCandidate(RefreshToken $candidate): array
    {
        return [$candidate->isUsed(), $candidate->isExpired(), (string) $candidate->user_id];
    }

    /**
     * Revoke a refresh token if the caller can present it. Best-effort: silent
     * on miss so logout doesn't leak whether a token was active. Deleted rather
     * than marked used, for the reason given on revokeSession().
     */
    public function revoke(string $presentedRaw): void
    {
        $row = $this->findCandidate($presentedRaw);

        if ($row === null || $row->isUsed()) {
            return;
        }

        DB::transaction(function () use ($row): void {
            DeviceToken::query()->where('refresh_token_id', $row->id)->delete();
            $row->delete();
        });
    }

    /**
     * End one session: the access token and every refresh token minted with it.
     *
     * Revoked refresh tokens are deleted rather than marked used: a used token
     * that comes back is treated as a replay and burns every session the user
     * has, so a signed-out device retrying its refresh would log the user out
     * of all their other devices.
     */
    public function revokeSession(PersonalAccessToken $accessToken): void
    {
        DB::transaction(function () use ($accessToken): void {
            $sessionTokens = RefreshToken::query()
                ->where('personal_access_token_id', $accessToken->getKey())
                ->whereNull('used_at');

            DeviceToken::query()->whereIn('refresh_token_id', (clone $sessionTokens)->select('id'))->delete();
            $sessionTokens->delete();

            $accessToken->delete();
        });
    }

    /**
     * Sign the user out everywhere: burns every refresh token and deletes
     * every access token.
     */
    public function revokeAllSessions(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->burnAllForUser($user);
            $user->tokens()->delete();
        });
    }

    /**
     * Force every still-active refresh token for the given user into the
     * "used" state in one update. Used by sensitive actions such as
     * password reset, where the security policy is "log them out everywhere".
     * The push devices those sessions registered are dropped with them.
     *
     * @return int number of rows burnt
     */
    public function burnAllForUser(User $user): int
    {
        return $this->burnEverySessionOf($user->id);
    }

    /**
     * Burn every session except the one making the request (password
     * change): its refresh token stays live, the others are burnt along with
     * the push devices they registered. Without a current access token there
     * is no session to keep, so everything is burnt.
     *
     * @return int number of rows burnt
     */
    public function burnOtherSessions(User $user, ?PersonalAccessToken $current): int
    {
        $currentId = $current?->getKey();

        if (! is_int($currentId) && ! is_string($currentId)) {
            return $this->burnAllForUser($user);
        }

        return DB::transaction(function () use ($user, $currentId): int {
            DeviceToken::query()
                ->where('user_id', $user->id)
                ->whereNotNull('refresh_token_id')
                ->whereNotIn('refresh_token_id', RefreshToken::query()->select('id')->where('personal_access_token_id', $currentId))
                ->delete();

            return RefreshToken::query()
                ->where('user_id', $user->id)
                ->whereNull('used_at')
                ->where(function (Builder $query) use ($currentId): void {
                    $query->whereNull('personal_access_token_id')
                        ->orWhere('personal_access_token_id', '!=', $currentId);
                })
                ->update(['used_at' => Carbon::now()]);
        });
    }

    /**
     * The live refresh token of the session an access token belongs to, so
     * a device registered from that session can follow it. Null for a
     * request without one (cookie sessions, tokens minted outside issue()).
     */
    public function liveIdForAccessToken(?PersonalAccessToken $accessToken): ?string
    {
        $accessTokenId = $accessToken?->getKey();

        if (! is_int($accessTokenId) && ! is_string($accessTokenId)) {
            return null;
        }

        $id = RefreshToken::query()
            ->where('personal_access_token_id', $accessTokenId)
            ->whereNull('used_at')
            ->where('expires_at', '>', Carbon::now())
            ->value('id');

        return is_string($id) ? $id : null;
    }

    private function burnEverySessionOf(string $userId): int
    {
        return DB::transaction(function () use ($userId): int {
            DeviceToken::query()
                ->where('user_id', $userId)
                ->whereNotNull('refresh_token_id')
                ->delete();

            return RefreshToken::query()
                ->where('user_id', $userId)
                ->whereNull('used_at')
                ->update(['used_at' => Carbon::now()]);
        });
    }

    /**
     * Looks up the candidate row for a presented raw refresh token.
     *
     * We embed the row ID (a ULID) in the raw token itself so we can do a single
     * primary-key read; the hash is still verified before we trust the row.
     */
    private function findCandidate(string $presentedRaw): ?RefreshToken
    {
        $rowId = $this->extractRowId($presentedRaw);
        if ($rowId === null) {
            return null;
        }

        /** @var RefreshToken|null $row */
        $row = RefreshToken::query()->find($rowId);

        if ($row === null) {
            return null;
        }

        return $this->hasher->check($presentedRaw, $row->token_hash) ? $row : null;
    }

    private function extractRowId(string $presentedRaw): ?string
    {
        // Raw format: rt_<ULID-26-base32><random>
        if (! str_starts_with($presentedRaw, 'rt_')) {
            return null;
        }

        $candidate = substr($presentedRaw, 3, 26);
        if (strlen($candidate) !== 26) {
            return null;
        }

        // Normalise case to match the lowercase ULID convention used by
        // HasUlids::newUniqueId — so a client that round-tripped the token
        // through an upper/lower-cased channel still resolves.
        return strtolower($candidate);
    }

    /**
     * Mint a raw refresh token whose first 26 chars after the `rt_` prefix is
     * a ULID — letting us look the row up directly without scanning.
     */
    private function generateRawRefreshToken(string $rowId): string
    {
        return 'rt_' . $rowId . Str::random(16);
    }

    /**
     * @param array<string, mixed>|null $details
     *
     * @throws DomainException
     */
    private function fail(ErrorCode $code, ?array $details = null): never
    {
        throw new DomainException($code, details: $details);
    }
}
