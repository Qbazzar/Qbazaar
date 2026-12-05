<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Message;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Whether a photo's stored original is known to carry no camera metadata
 * (`media.metadata_stripped_at`). The API hands out an original only then;
 * until {@see PhotoMetadataStripper} has checked it, clients get the
 * conversions, which are re-encoded and never carried any.
 */
final class PhotoMetadata
{
    public const string COLUMN = 'metadata_stripped_at';

    /** The collections whose originals the API serves (GET /media/{media}/original). */
    public const array COLLECTIONS = ['images', Message::IMAGE_COLLECTION];

    public static function covers(Media $media): bool
    {
        return in_array($media->collection_name, self::COLLECTIONS, true);
    }

    public static function isStripped(Media $media): bool
    {
        return $media->getAttribute(self::COLUMN) !== null;
    }

    /**
     * Saved through the model, so the ad detail cache drops the entry and
     * the next response carries the original's link. Only the changed
     * columns are written, never the custom properties another job may be
     * saving.
     */
    public static function markStripped(Media $media): void
    {
        $media->setAttribute(self::COLUMN, now());
        $media->save();
    }
}
