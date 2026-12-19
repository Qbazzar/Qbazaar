<?php

declare(strict_types=1);

namespace App\Services\Auth\Social;

use App\Enums\SocialProvider;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;

/**
 * Checks a Facebook user access token with the Graph API: debug_token (with
 * the app's own id|secret) must say the token is valid, unexpired and issued
 * to our app, then /me gives the id, name and email. A token from another app
 * is rejected, so a token minted for someone else's app cannot sign in here.
 * An account without an email cannot be linked or created: AUTH_016.
 */
final class FacebookGraphVerifier implements SocialTokenVerifier
{
    public function __construct(
        private readonly HttpClient $http,
    ) {}

    public function verify(SocialProvider $provider, string $idToken): SocialIdentity
    {
        $appId = $this->setting('app_id');
        $secret = $this->setting('app_secret');

        $tokenOwner = $this->assertTokenIssuedToUs($idToken, $appId, $secret);

        $me = $this->get('/me', [
            'fields' => 'id,name,email',
            'access_token' => $idToken,
            'appsecret_proof' => hash_hmac('sha256', $idToken, $secret),
        ]);

        $id = $me['id'] ?? null;
        $this->assertTokenBelongsTo($id, $tokenOwner);
        $email = $me['email'] ?? null;

        if (! is_string($id) || $id === '') {
            throw new DomainException(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID);
        }

        if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException(ErrorCode::AUTH_SOCIAL_EMAIL_MISSING);
        }

        $name = $me['name'] ?? null;

        return new SocialIdentity(SocialProvider::FACEBOOK, $id, strtolower($email), is_string($name) && $name !== '' ? $name : null);
    }

    private function assertTokenIssuedToUs(string $token, string $appId, string $secret): string
    {
        $data = $this->get('/debug_token', ['input_token' => $token, 'access_token' => $appId . '|' . $secret])['data'] ?? null;
        $data = is_array($data) ? $data : [];

        $expiresAt = $data['expires_at'] ?? 0;
        $expired = is_int($expiresAt) && $expiresAt > 0 && $expiresAt < time();

        $userId = (string) ($data['user_id'] ?? '');

        if (($data['is_valid'] ?? false) !== true || ($data['type'] ?? null) !== 'USER' || $userId === ''
            || (string) ($data['app_id'] ?? '') !== $appId || $expired) {
            throw new DomainException(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID);
        }

        return $userId;
    }

    /** The token must belong to the very account /me describes, not an app or page token. */
    private function assertTokenBelongsTo(mixed $meId, string $tokenOwner): void
    {
        if (! is_string($meId) || $meId === '' || ! hash_equals($tokenOwner, $meId)) {
            throw new DomainException(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID);
        }
    }

    private function setting(string $key): string
    {
        $value = config('services.facebook.' . $key);

        if (! is_string($value) || $value === '') {
            throw new DomainException(ErrorCode::AUTH_SOCIAL_PROVIDER_UNAVAILABLE);
        }

        return $value;
    }

    /**
     * @param array<string, string> $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query): array
    {
        $version = (string) config('services.facebook.graph_version');

        try {
            $response = $this->http->timeout(5)->get('https://graph.facebook.com/' . $version . $path, $query);
        } catch (ConnectionException $exception) {
            // The message of a connection error can carry the request URL, and that URL carries the app secret.
            Log::warning('Facebook Graph API is unreachable.', ['exception' => $exception::class]);

            throw new DomainException(ErrorCode::AUTH_SOCIAL_PROVIDER_UNAVAILABLE);
        }

        return $this->body($response);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Response $response): array
    {
        if ($response->serverError()) {
            throw new DomainException(ErrorCode::AUTH_SOCIAL_PROVIDER_UNAVAILABLE);
        }

        if ($response->failed()) {
            throw new DomainException(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID);
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }
}
