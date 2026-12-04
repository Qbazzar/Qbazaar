<?php

declare(strict_types=1);

namespace Database\Seeders\LoadTest;

use App\Enums\AccountType;
use App\Enums\AdShipping;
use App\Enums\AdStatus;
use App\Enums\AdType;
use App\Enums\Condition;
use App\Enums\UserStatus;
use App\Models\Ad;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\Catalog\Listings;
use Database\Seeders\Demo\Catalog\People;
use Database\Seeders\Demo\DemoRandom;

/**
 * Builds the rows of one chunk as plain arrays for a bulk insert: no models,
 * so no observers, no Scout sync and no activity log per row. Every row of a
 * table has the same keys in the same order, as a multi-row INSERT needs.
 */
final readonly class LoadFixtureRows
{
    /**
     * Final status of a listing => its share; ACTIVE takes what is left.
     *
     * @var array<string, float>
     */
    private const array STATUS_SHARES = [
        'sold' => 0.05,
        'expired' => 0.05,
        'pending' => 0.02,
        'draft' => 0.02,
    ];

    private const float FEATURED_SHARE = 0.03;

    private const float DELIVERY_SHARE = 0.3;

    /** @var list<string> */
    private const array DELIVERY_FEES = ['15.00', '25.00', '35.00', '50.00'];

    /**
     * The handful of photos every fixture gallery points at: name, width,
     * height and bytes. No file is written for them (see DOCS/LOAD-TEST.md).
     *
     * @var list<array{0: string, 1: int, 2: int, 3: int}>
     */
    private const array PLACEHOLDERS = [
        ['load-placeholder-1', 1600, 1200, 412_337],
        ['load-placeholder-2', 1200, 1600, 388_102],
        ['load-placeholder-3', 1920, 1080, 503_918],
        ['load-placeholder-4', 1080, 1080, 296_455],
        ['load-placeholder-5', 1600, 900, 351_270],
        ['load-placeholder-6', 1280, 960, 274_841],
        ['load-placeholder-7', 2048, 1536, 621_064],
        ['load-placeholder-8', 1024, 768, 198_733],
    ];

    /** The conversions Ad registers, marked done so the API serves their URLs. */
    private const string GENERATED_CONVERSIONS = '{"thumbnail":true,"medium":true,"large":true,"original_webp":true}';

    private int $businessUsers;

    private int $lifetimeDays;

    private string $adMorphClass;

    private string $mediaDisk;

    private string $conversionsDisk;

    public function __construct(
        private LoadFixtureOptions $options,
        private LoadFixtureIds $ids,
        private LoadFixtureCatalog $catalog,
        private string $passwordHash,
        private CarbonImmutable $now,
    ) {
        $this->businessUsers = $options->businessUsers();
        $this->lifetimeDays = (int) config('qbazaar.ads.lifetime_days');
        $this->adMorphClass = (new Ad)->getMorphClass();
        $this->mediaDisk = (string) config('media-library.disk_name');
        $this->conversionsDisk = (string) config('qbazaar.uploads.public_disk');
    }

    /**
     * @return array<string, mixed>
     */
    public function user(int $index, DemoRandom $random): array
    {
        $language = $this->languageOf($index);
        $joined = $this->now->subMinutes($random->int(60 * 24 * 2, 60 * 24 * 730));
        $business = $this->isBusiness($index);

        return [
            'id' => $this->ids->user($index),
            'full_name' => $random->pick(People::FIRST_NAMES)[$language] . ' ' . $random->pick(People::FAMILY_NAMES)[$language],
            'email' => $this->ids->email($index),
            'phone' => $this->ids->phone($index),
            'password' => $this->passwordHash,
            'account_type' => $business ? AccountType::BUSINESS->value : AccountType::PRIVATE_INDIVIDUAL->value,
            'business_verified_at' => $business ? $joined->addDay() : null,
            'status' => UserStatus::ACTIVE->value,
            'email_verified' => $random->chance(0.7),
            'phone_verified' => true,
            'language' => $language,
            'last_login_at' => $this->now->subMinutes($random->int(5, 60 * 24 * 30)),
            'created_at' => $joined,
            'updated_at' => $joined,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function businessProfile(int $index, DemoRandom $random): array
    {
        $language = $this->languageOf($index);
        $business = $random->pick(People::BUSINESSES);

        return [
            'user_id' => $this->ids->user($index),
            'business_name' => $business[$language] . ' ' . $index,
            'about' => $language === 'ar' ? $business['about_ar'] : $business['about_en'],
            'contact_phone' => $this->ids->phone($index),
            'contact_email' => $this->ids->email($index),
            'created_at' => $this->now,
            'updated_at' => $this->now,
        ];
    }

    public function isBusiness(int $userIndex): bool
    {
        return $userIndex < $this->businessUsers;
    }

    /**
     * One listing and its gallery.
     *
     * @return array{ad: array<string, mixed>, media: list<array<string, mixed>>}
     */
    public function listing(int $index, DemoRandom $random, Listings $listings): array
    {
        $seller = $this->pickSeller($random);
        $language = $this->languageOf($seller);
        $category = $random->pick($this->catalog->categories);
        $district = $random->pick($this->catalog->districts);
        $draft = $listings->draft($category['slug'], $category['parent_slug'], $language, $district['name'][$language]);
        $status = $this->pickStatus($random);
        $dates = $this->datesFor($status, $random);
        $delivery = $random->chance(self::DELIVERY_SHARE);
        $views = $status === AdStatus::DRAFT || $status === AdStatus::PENDING ? 0 : $random->int(0, 3_000);

        $ad = [
            'id' => $this->ids->ad($index),
            'user_id' => $this->ids->user($seller),
            'category_id' => $category['id'],
            'location_id' => $district['id'],
            'latitude' => $this->jitter($district['lat'], $random),
            'longitude' => $this->jitter($district['lng'], $random),
            'title' => $draft->title,
            'description' => $draft->description,
            'price' => $draft->price,
            'price_type' => $draft->priceType->value,
            'currency' => 'QAR',
            'condition' => $draft->hasCondition ? $random->pick(Condition::cases())->value : null,
            'ad_type' => AdType::OFFERING->value,
            'shipping' => $delivery ? AdShipping::DELIVERY->value : AdShipping::PICKUP_ONLY->value,
            'shipping_fee' => $delivery ? $random->pick(self::DELIVERY_FEES) : null,
            'quantity' => 1,
            'status' => $status->value,
            'seller_active' => true,
            'seller_type' => $this->isBusiness($seller) ? AccountType::BUSINESS->value : AccountType::PRIVATE_INDIVIDUAL->value,
            'custom_fields' => $draft->customFields === null ? null : json_encode($draft->customFields, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'views_count' => $views,
            'favorites_count' => intdiv($views, $random->int(15, 60)),
            'featured' => $status === AdStatus::ACTIVE && $random->chance(self::FEATURED_SHARE),
            ...$dates,
        ];

        return ['ad' => $ad, 'media' => $this->gallery($index, $ad['id'], $dates['created_at'], $random)];
    }

    /**
     * Seven members in ten use the site in Arabic. A function of the index,
     * so a listing knows its seller's language without reading the user.
     *
     * @return 'ar'|'en'
     */
    private function languageOf(int $userIndex): string
    {
        return $userIndex % 10 < 7 ? 'ar' : 'en';
    }

    /**
     * Skewed towards the first users, who are the business accounts: a few
     * sellers list a lot and most list a little, as on a real marketplace.
     */
    private function pickSeller(DemoRandom $random): int
    {
        $roll = $random->int(0, 999_999) / 1_000_000;

        return min($this->options->users - 1, (int) floor($this->options->users * $roll * $roll));
    }

    private function pickStatus(DemoRandom $random): AdStatus
    {
        $roll = $random->int(0, 9_999) / 10_000;

        foreach (self::STATUS_SHARES as $status => $share) {
            if ($roll < $share) {
                return AdStatus::from($status);
            }

            $roll -= $share;
        }

        return AdStatus::ACTIVE;
    }

    /**
     * Live listings were published within their lifetime, so none expires
     * during a test run that starts soon after seeding.
     *
     * @return array{submitted_at: ?CarbonImmutable, published_at: ?CarbonImmutable, expires_at: ?CarbonImmutable, created_at: CarbonImmutable, updated_at: CarbonImmutable}
     */
    private function datesFor(AdStatus $status, DemoRandom $random): array
    {
        $daysAgo = match ($status) {
            AdStatus::ACTIVE => $random->int(0, max(0, $this->lifetimeDays - 8)),
            AdStatus::SOLD => $random->int(5, 90),
            AdStatus::EXPIRED => $random->int($this->lifetimeDays + 1, $this->lifetimeDays + 120),
            default => $random->int(0, 3),
        };
        $created = $this->now->subDays($daysAgo)->subMinutes($random->int(60, 60 * 20));
        $published = in_array($status, [AdStatus::DRAFT, AdStatus::PENDING], true) ? null : $created->addMinutes($random->int(30, 600));

        return [
            'submitted_at' => $status === AdStatus::DRAFT ? null : $created,
            'published_at' => $published,
            'expires_at' => $published?->addDays($this->lifetimeDays),
            'created_at' => $created,
            'updated_at' => $published ?? $created,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function gallery(int $adIndex, string $adId, CarbonImmutable $createdAt, DemoRandom $random): array
    {
        $count = $random->int(1, 2 * $this->options->mediaPerAd - 1);
        $rows = [];

        for ($position = 0; $position < $count; $position++) {
            [$name, $width, $height, $bytes] = $random->pick(self::PLACEHOLDERS);

            $rows[] = [
                'model_type' => $this->adMorphClass,
                'model_id' => $adId,
                'uuid' => $this->ids->mediaUuid($adIndex, $position),
                'collection_name' => 'images',
                'name' => $name,
                'file_name' => $name . '.jpg',
                'mime_type' => 'image/jpeg',
                'disk' => $this->mediaDisk,
                'conversions_disk' => $this->conversionsDisk,
                'size' => $bytes,
                'manipulations' => '[]',
                'custom_properties' => json_encode(['width' => $width, 'height' => $height, 'load_fixture' => $this->options->run], JSON_THROW_ON_ERROR),
                'generated_conversions' => self::GENERATED_CONVERSIONS,
                'responsive_images' => '[]',
                'order_column' => $position + 1,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];
        }

        return $rows;
    }

    /**
     * A few hundred metres around the district centre. SQLite hands decimals
     * back as floats, MariaDB as strings.
     */
    private function jitter(float|string|null $coordinate, DemoRandom $random): ?string
    {
        if ($coordinate === null) {
            return null;
        }

        return number_format((float) $coordinate + $random->int(-80, 80) / 10_000, 7, '.', '');
    }
}
