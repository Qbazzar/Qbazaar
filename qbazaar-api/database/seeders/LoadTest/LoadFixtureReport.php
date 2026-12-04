<?php

declare(strict_types=1);

namespace Database\Seeders\LoadTest;

/**
 * What one run wrote, and what it found already written by an earlier run.
 */
final class LoadFixtureReport
{
    public int $usersWritten = 0;

    public int $usersFound = 0;

    public int $adsWritten = 0;

    public int $adsFound = 0;

    public int $mediaWritten = 0;

    /**
     * @return list<array{string, string, string}>
     */
    public function rows(): array
    {
        return [
            ['Members', number_format($this->usersWritten), number_format($this->usersFound)],
            ['Listings', number_format($this->adsWritten), number_format($this->adsFound)],
            ['Media rows', number_format($this->mediaWritten), '-'],
        ];
    }
}
