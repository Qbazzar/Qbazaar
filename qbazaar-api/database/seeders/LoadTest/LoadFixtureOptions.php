<?php

declare(strict_types=1);

namespace Database\Seeders\LoadTest;

/**
 * What one `qbazaar:load-fixtures` run generates. The run number and the
 * seed together name the data: the same pair always produces the same rows
 * with the same ids, which is what makes a stopped run resumable.
 */
final readonly class LoadFixtureOptions
{
    public const int MIN_RUN = 1;

    public const int MAX_RUN = 9;

    /** Fixture phone numbers keep 6 digits for the user index. */
    public const int MAX_USERS = 999_999;

    public const int MAX_ADS = 2_000_000;

    /** An average of 10 keeps the largest gallery (19) under qbazaar.ads.max_images. */
    public const int MAX_MEDIA_PER_AD = 10;

    /**
     * @param int $mediaPerAd average photos per listing; each gets between 1 and twice that minus one
     * @param float $businessShare share of the users that are business accounts (they list the most)
     * @param int $chunk users or listings written per transaction
     */
    public function __construct(
        public int $ads = 100_000,
        public int $users = 20_000,
        public int $mediaPerAd = 10,
        public float $businessShare = 0.1,
        public int $seed = 974,
        public int $run = 1,
        public int $chunk = 1_000,
    ) {}

    public function businessUsers(): int
    {
        return (int) round($this->users * $this->businessShare);
    }

    public function userChunks(): int
    {
        return intdiv($this->users + $this->chunk - 1, $this->chunk);
    }

    public function adChunks(): int
    {
        return intdiv($this->ads + $this->chunk - 1, $this->chunk);
    }

    /**
     * @return array{0: int, 1: int} first index and the index after the last one
     */
    public function bounds(int $chunk, int $total): array
    {
        $first = $chunk * $this->chunk;

        return [$first, min($total, $first + $this->chunk)];
    }
}
