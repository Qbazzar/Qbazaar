<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\AccountType;
use App\Models\User;
use App\Services\Catalog\HomeFeedCache;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The home feed embeds the picture of the featured companies, so a company
 * that uploads, replaces or removes its logo drops the cached feed and the
 * next visitor sees the change at once. Everything else that shows a user
 * picture (companies, profile, followers, reviews, blocked list) reads the
 * database on every request.
 */
class UserAvatarCacheObserver implements ShouldHandleEventsAfterCommit
{
    public function saved(Media $media): void
    {
        $this->dropHomeFeedForCompany($media);
    }

    public function deleted(Media $media): void
    {
        $this->dropHomeFeedForCompany($media);
    }

    private function dropHomeFeedForCompany(Media $media): void
    {
        if ($media->collection_name !== 'avatar' || $media->model_type !== (new User)->getMorphClass()) {
            return;
        }

        $isCompany = User::withTrashed()
            ->whereKey($media->model_id)
            ->where('account_type', AccountType::BUSINESS->value)
            ->exists();

        if ($isCompany) {
            // Resolved here, not in the constructor: observers are built at boot.
            app(HomeFeedCache::class)->flush();
        }
    }
}
