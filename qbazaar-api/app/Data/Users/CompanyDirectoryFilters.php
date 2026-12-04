<?php

declare(strict_types=1);

namespace App\Data\Users;

/**
 * What narrows the companies directory: a name, and a category and a place
 * the company has an active ad in (each with everything under it).
 */
final readonly class CompanyDirectoryFilters
{
    public function __construct(
        public ?string $term = null,
        public ?string $categoryId = null,
        public ?string $locationId = null,
    ) {}

    public function isEmpty(): bool
    {
        return ($this->term === null || $this->term === '')
            && $this->categoryId === null
            && $this->locationId === null;
    }

    public function filtersAds(): bool
    {
        return $this->categoryId !== null || $this->locationId !== null;
    }
}
