<?php

declare(strict_types=1);

namespace App\Services\Ads;

use App\Enums\AdStatus;
use App\Enums\SanctionAction;
use App\Enums\SanctionReason;
use App\Models\Ad;
use App\Models\ModerationSanction;
use App\Models\User;

/**
 * The reason an owner is shown next to a REJECTED or BLOCKED ad: the preset
 * reason staff picked, worded in the viewer's language. The internal staff
 * note never leaves this class.
 *
 * A page of ads costs one query ({@see mark()}); a single ad resolves lazily.
 */
class AdStatusReasons
{
    private const string ATTRIBUTE = 'status_reason';

    /**
     * Sets `status_reason` on the owner's own rejected / suspended ads.
     *
     * @param iterable<Ad> $ads
     */
    public function mark(?User $viewer, iterable $ads): void
    {
        $ads = is_array($ads) ? $ads : iterator_to_array($ads, false);
        $blocked = [];

        foreach ($ads as $ad) {
            if ($viewer === null || $ad->user_id !== $viewer->id) {
                continue;
            }

            $ad->status === AdStatus::BLOCKED ? $blocked[] = $ad : $this->set($ad, $this->rejectedReason($ad));
        }

        $this->markBlocked($blocked);
    }

    /**
     * @return array{code: string, label: string}|null
     */
    public function for(Ad $ad, ?User $viewer): ?array
    {
        if ($viewer === null || $ad->user_id !== $viewer->id) {
            return null;
        }

        if (! array_key_exists(self::ATTRIBUTE, $ad->getAttributes())) {
            $this->mark($viewer, [$ad]);
        }

        /** @var array{code: string, label: string}|null */
        return $ad->getAttribute(self::ATTRIBUTE);
    }

    /**
     * @param list<Ad> $blocked
     */
    private function markBlocked(array $blocked): void
    {
        if ($blocked === []) {
            return;
        }

        $reasons = ModerationSanction::query()
            ->where('subject_type', SanctionAction::SUBJECT_AD)
            ->where('action', SanctionAction::AD_SUSPENDED->value)
            ->whereIn('subject_id', array_map(static fn (Ad $ad): string => $ad->id, $blocked))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['subject_id', 'reason'])
            ->pluck('reason', 'subject_id');

        foreach ($blocked as $ad) {
            $this->set($ad, $this->describe($reasons->get($ad->id)));
        }
    }

    /**
     * @return array{code: string, label: string}|null
     */
    private function rejectedReason(Ad $ad): ?array
    {
        if ($ad->status !== AdStatus::REJECTED) {
            return null;
        }

        return $this->describe(SanctionReason::tryFrom((string) ($ad->moderation_result?->details['reason'] ?? '')));
    }

    /**
     * @return array{code: string, label: string}|null
     */
    private function describe(?SanctionReason $reason): ?array
    {
        return $reason === null ? null : ['code' => $reason->value, 'label' => $reason->userLabel(app()->getLocale())];
    }

    /**
     * @param array{code: string, label: string}|null $reason
     */
    private function set(Ad $ad, ?array $reason): void
    {
        $ad->forceFill([self::ATTRIBUTE => $reason])->syncOriginalAttribute(self::ATTRIBUTE);
    }
}
