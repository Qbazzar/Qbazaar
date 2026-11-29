<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DevicePlatform;
use Database\Factories\DeviceTokenFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A push token for one of a user's browsers/devices: an FCM registration
 * token for web and Android, a raw APNs device token for iOS.
 *
 * The token is globally unique — a device belongs to whoever logged in last,
 * so re-registering an existing token re-points the row at the new user
 * instead of duplicating it (see RegisterDeviceTokenAction).
 *
 * `refresh_token_id` is the session that registered the device. When that
 * session ends the device stops receiving pushes; rows without one (older
 * registrations) follow the user until a burn-all removes them.
 *
 * @property string $id
 * @property string $user_id
 * @property string|null $refresh_token_id
 * @property string $token
 * @property DevicePlatform $platform
 * @property Carbon|null $last_used_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property User $user
 * @property RefreshToken|null $refreshToken
 */
class DeviceToken extends Model
{
    /** @use HasFactory<DeviceTokenFactory> */
    use HasFactory, HasUlids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'refresh_token_id',
        'token',
        'platform',
        'last_used_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform' => DevicePlatform::class,
            'last_used_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<RefreshToken, $this> */
    public function refreshToken(): BelongsTo
    {
        return $this->belongsTo(RefreshToken::class);
    }

    /**
     * Devices whose session is still alive: not linked to a session, or
     * linked to a refresh token that is neither used nor expired. One EXISTS
     * on the refresh token's primary key, inside the same query.
     *
     * @param Builder<DeviceToken> $query
     * @return Builder<DeviceToken>
     */
    public function scopeWithLiveSession(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->whereNull('refresh_token_id')
                ->orWhereHas('refreshToken', function (Builder $session): void {
                    $session->whereNull('used_at')->where('expires_at', '>', Carbon::now());
                });
        });
    }
}
