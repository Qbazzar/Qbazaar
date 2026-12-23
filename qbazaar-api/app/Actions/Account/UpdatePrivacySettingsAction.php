<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Data\Account\PrivacySettings;
use App\Models\Ad;
use App\Models\User;
use App\Services\Ads\AdDetailCache;
use Illuminate\Database\Eloquent\Collection;

/**
 * Replaces the user's privacy preferences with the validated payload.
 *
 * The Form Request guarantees every key is present so we can construct the
 * DTO directly without merging into existing state — keeps the resulting
 * row diffable in the activity log if we wire that up later.
 */
class UpdatePrivacySettingsAction
{
    private const int CHUNK = 500;

    public function __construct(private readonly AdDetailCache $detailCache) {}

    /**
     * @param array{show_phone: bool, show_email: bool, allow_chat: bool, indexed_by_search: bool} $payload
     */
    public function execute(User $user, array $payload): PrivacySettings
    {
        $settings = new PrivacySettings(
            show_phone: $payload['show_phone'],
            show_email: $payload['show_email'],
            allow_chat: $payload['allow_chat'],
            indexed_by_search: $payload['indexed_by_search'],
        );

        $before = $user->privacySettings();

        $user->forceFill(['privacy_settings' => $settings])->save();

        if ($before->show_phone !== $settings->show_phone || $before->show_email !== $settings->show_email) {
            $this->forgetAdDetails($user);
        }

        return $settings;
    }

    /** The cached detail carries the seller card, so it must not outlive the old setting. */
    private function forgetAdDetails(User $user): void
    {
        Ad::query()->where('user_id', $user->id)->select('id')->chunkById(
            self::CHUNK,
            fn (Collection $ads) => $this->detailCache->forgetMany($ads->pluck('id')->map(strval(...))->values()->all()),
        );
    }
}
