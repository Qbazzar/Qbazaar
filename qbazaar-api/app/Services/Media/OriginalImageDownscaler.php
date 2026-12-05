<?php

declare(strict_types=1);

namespace App\Services\Media;

use Illuminate\Support\Str;
use Spatie\Image\Enums\Fit;
use Spatie\Image\Image;

/**
 * Bounds the stored size of uploaded originals: an image whose longest side
 * exceeds `qbazaar.uploads.original_max_side_px` is shrunk in place. Also
 * re-encodes originals that carry metadata ({@see PhotoMetadataStripper}).
 * Runs on the queue only — decoding a phone photo takes tens of MB and up to
 * a second, which an upload request must not pay for.
 */
class OriginalImageDownscaler
{
    private const QUALITY = 85;

    /**
     * @return bool whether the file was replaced
     */
    public function shrink(string $path, string $extension): bool
    {
        $maxSide = (int) config('qbazaar.uploads.original_max_side_px');
        $size = @getimagesize($path);

        if ($size === false || max($size[0], $size[1]) <= $maxSide) {
            return false;
        }

        return $this->rewrite($path, $extension, $maxSide);
    }

    /**
     * Re-encodes the image in place: the EXIF orientation is applied to the
     * pixels and no metadata survives (GD writes none), bounded to $maxSide
     * when given. The new file is written next to $path and renamed over it,
     * so a conversion job reading the original never sees a half-written
     * file.
     *
     * @return bool whether the file was replaced
     */
    public function rewrite(string $path, string $extension, ?int $maxSide = null): bool
    {
        $rewritten = dirname($path) . DIRECTORY_SEPARATOR . '.' . Str::random(16) . '.' . $extension;

        try {
            $image = Image::useImageDriver((string) config('media-library.image_driver', 'gd'))->loadFile($path);

            if ($maxSide !== null) {
                $image->fit(Fit::Max, $maxSide, $maxSide);
            }

            $image->quality(self::QUALITY)->save($rewritten);

            $replaced = rename($rewritten, $path);
        } finally {
            if (is_file($rewritten)) {
                @unlink($rewritten);
            }
        }

        clearstatcache(true, $path);

        return $replaced;
    }
}
