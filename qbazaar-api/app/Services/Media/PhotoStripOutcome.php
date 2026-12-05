<?php

declare(strict_types=1);

namespace App\Services\Media;

/**
 * What {@see PhotoMetadataStripper::strip()} did with one original.
 */
enum PhotoStripOutcome: string
{
    /** Re-encoded upright, without metadata, and written back. */
    case STRIPPED = 'stripped';

    /** Nothing to remove: marked as it is. */
    case ALREADY_CLEAN = 'already_clean';

    /** The media row or its file is gone. */
    case MISSING = 'missing';

    /** Not an image GD can read; the original stays withheld. */
    case UNREADABLE = 'unreadable';

    /** Too many pixels to decode safely in a worker; the original stays withheld. */
    case TOO_LARGE = 'too_large';

    public function leavesOriginalWithheld(): bool
    {
        return $this === self::UNREADABLE || $this === self::TOO_LARGE;
    }
}
