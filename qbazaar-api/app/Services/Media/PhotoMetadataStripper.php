<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Jobs\Media\StripPhotoMetadataJob;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Keeps camera metadata (GPS position, device, time) of ad and chat photos
 * off the served originals. The upload request only reads the file's
 * headers; re-encoding happens on the queue ({@see StripPhotoMetadataJob}),
 * with the orientation applied to the pixels, so the photo stays upright
 * without its EXIF tag.
 */
class PhotoMetadataStripper
{
    // About 160 MB decoded, twice that while rotating: a larger photo stays
    // withheld rather than risk a worker's memory.
    public const int MAX_PIXELS = 40_000_000;

    public function __construct(
        private readonly MediaStorage $storage,
        private readonly PhotoMetadataInspector $inspector,
        private readonly OriginalImageDownscaler $encoder,
    ) {}

    /**
     * Right after a photo is stored: a clean original on a local disk (the
     * web prepares its photos in the browser) is marked at once, anything
     * else is checked and stripped on the queue.
     */
    public function afterUpload(Media $media): void
    {
        if (! PhotoMetadata::covers($media) || PhotoMetadata::isStripped($media)) {
            return;
        }

        if ($this->storage->isLocal($media) && $this->inspector->isClean($media->getPath())) {
            PhotoMetadata::markStripped($media);

            return;
        }

        StripPhotoMetadataJob::dispatch((int) $media->getKey());
    }

    /**
     * Idempotent: a marked original is skipped and a clean one is only
     * marked. Throws when the rewrite fails, so the photo stays withheld and
     * the job retries. Holds the original's rewrite lock, so the ad photo downscale
     * never writes over it at the same time.
     */
    public function strip(Media $media): PhotoStripOutcome
    {
        return $this->storage->whileRewritingOriginal($media, function () use ($media): PhotoStripOutcome {
            $current = Media::query()->whereKey($media->getKey())->first();

            if ($current === null) {
                return PhotoStripOutcome::MISSING;
            }

            if (PhotoMetadata::isStripped($current)) {
                return PhotoStripOutcome::ALREADY_CLEAN;
            }

            $outcome = $this->storage->withLocalCopy(
                $current,
                fn (string $path): PhotoStripOutcome => $this->clean($current, $path),
            ) ?? PhotoStripOutcome::MISSING;

            if ($outcome === PhotoStripOutcome::STRIPPED || $outcome === PhotoStripOutcome::ALREADY_CLEAN) {
                PhotoMetadata::markStripped($current);
            }

            return $outcome;
        });
    }

    private function clean(Media $media, string $path): PhotoStripOutcome
    {
        if ($this->inspector->isClean($path)) {
            return PhotoStripOutcome::ALREADY_CLEAN;
        }

        $size = @getimagesize($path);

        if ($size === false) {
            return PhotoStripOutcome::UNREADABLE;
        }

        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            return PhotoStripOutcome::TOO_LARGE;
        }

        $extension = strtolower(pathinfo($media->file_name, PATHINFO_EXTENSION));

        if (! $this->encoder->rewrite($path, $extension, $this->maxSide($media, max($size[0], $size[1])))) {
            // Throwing leaves the photo unmarked and withheld, and lets the
            // job retry a rename that failed for a passing reason.
            throw new RuntimeException('Photo metadata strip could not replace the original.');
        }

        $this->storage->storeOriginal($media, $path);
        $media->size = (int) filesize($path);

        return PhotoStripOutcome::STRIPPED;
    }

    /**
     * Ad photos get the bound the downscale would give them, so it has
     * nothing left to re-encode; chat photos keep their resolution.
     */
    private function maxSide(Media $media, int $longestSide): ?int
    {
        $maxSide = (int) config('qbazaar.uploads.original_max_side_px');

        return $media->collection_name === 'images' && $longestSide > $maxSide ? $maxSide : null;
    }
}
