<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\AdStatus;
use App\Enums\Condition;
use App\Models\Ad;
use App\Models\Category;
use App\Models\Favorite;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A marketplace busy enough to expose an N+1: live ads spread over several
 * sellers, categories and districts, each with photos, and business sellers
 * with a profile, an avatar and a cover. Everything is fixed (no random
 * category, place or condition) so the number of queries a page costs is the
 * same on every run.
 */
trait BuildsBusyMarketplace
{
    use CreatesAds;

    /** Electronics leaves, so the electronics filter matches every busy ad; mobile phones carry card fields. */
    private const array BUSY_CATEGORY_SLUGS = ['cameras', 'computers-and-laptops', 'mobile-phones', 'tvs'];

    /** Doha districts, so the Doha filter matches every busy ad. */
    private const array BUSY_DISTRICT_SLUGS = ['al-sadd', 'old-doha', 'west-bay'];

    /**
     * Active business accounts with a verified profile, an avatar and a cover;
     * the first `$featured` of them are featured by staff.
     *
     * @return Collection<int, User>
     */
    protected function busyBusinesses(int $count, int $featured = 0): Collection
    {
        return Collection::times($count, function (int $number) use ($featured): User {
            $company = User::factory()->business()->create(['full_name' => "Busy Shop {$number}"]);
            $company->forceFill(['business_verified_at' => now()])->save();
            $company->businessProfile()->forceCreate([
                'business_name' => "Busy Trading {$number}",
                'about' => str_repeat('Phones, laptops and cameras. ', 8),
                'featured_position' => $number <= $featured ? $number : null,
            ]);
            $this->attachUserMediaRow($company, 'avatar');
            $this->attachUserMediaRow($company, User::BUSINESS_COVER_COLLECTION);

            return $company;
        });
    }

    /**
     * Live ads dealt round-robin over the sellers, categories and districts,
     * each with three photos.
     *
     * @param Collection<int, User> $sellers
     * @param array<string, mixed> $overrides
     * @return Collection<int, Ad>
     */
    protected function listBusyAds(Collection $sellers, int $count, array $overrides = []): Collection
    {
        $sellers = $sellers->values();
        $categories = Category::query()->whereIn('slug', self::BUSY_CATEGORY_SLUGS)->orderBy('slug')->pluck('id');
        $districts = Location::query()->whereIn('slug', self::BUSY_DISTRICT_SLUGS)->orderBy('slug')->pluck('id');

        return Collection::times($count, function (int $number) use ($sellers, $categories, $districts, $overrides): Ad {
            $ad = $this->makeAd($sellers[$number % $sellers->count()], [
                'title' => "Camera bundle number {$number}",
                'category_id' => $categories[$number % $categories->count()],
                'location_id' => $districts[$number % $districts->count()],
                'condition' => Condition::USED->value,
                'price' => 500 + $number * 10,
                'status' => AdStatus::ACTIVE->value,
                'published_at' => now()->subMinutes($number),
                'expires_at' => now()->addDays(30),
                ...$overrides,
            ]);
            $this->attachImageRows($ad, 3);

            return $ad;
        });
    }

    /**
     * @param Collection<int, Ad> $ads
     */
    protected function favoriteEach(User $viewer, Collection $ads): void
    {
        foreach ($ads as $ad) {
            Favorite::query()->create(['user_id' => $viewer->id, 'ad_id' => $ad->id, 'created_at' => now()]);
        }
    }

    /** A media row without a file, enough for the card and profile URLs. */
    protected function attachUserMediaRow(User $user, string $collection): void
    {
        Media::query()->forceCreate([
            'model_type' => User::class,
            'model_id' => $user->id,
            'uuid' => (string) Str::uuid(),
            'collection_name' => $collection,
            'name' => $collection,
            'file_name' => "{$collection}.jpg",
            'mime_type' => 'image/jpeg',
            'disk' => 'public',
            'conversions_disk' => 'public',
            'size' => 1024,
            'manipulations' => [],
            'custom_properties' => [],
            'generated_conversions' => [],
            'responsive_images' => [],
            'order_column' => 1,
        ]);
    }
}
