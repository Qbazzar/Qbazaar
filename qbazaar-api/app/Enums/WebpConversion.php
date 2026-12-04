<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The WebP copies of an ad photo's JPEG sizes: the same box and fit, about
 * 40% fewer bytes, so a card or gallery photo paints sooner. The JPEG sizes
 * stay for clients that read only `sizes`.
 */
enum WebpConversion: string
{
    case THUMBNAIL = 'thumbnail_webp';
    case MEDIUM = 'medium_webp';
    case LARGE = 'large_webp';

    /** Visually the same as the q75 JPEG sizes they copy. */
    public const QUALITY = 80;

    /**
     * The JPEG size this copy matches, as named in `MediaResource::sizes`.
     *
     * @return 'thumbnail'|'medium'|'large'
     */
    public function size(): string
    {
        return match ($this) {
            self::THUMBNAIL => 'thumbnail',
            self::MEDIUM => 'medium',
            self::LARGE => 'large',
        };
    }

    /**
     * @return list<self>
     */
    public static function missingFor(Media $media): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $conversion): bool => ! $media->hasGeneratedConversion($conversion->value),
        ));
    }
}
