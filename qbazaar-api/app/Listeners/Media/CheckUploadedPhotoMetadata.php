<?php

declare(strict_types=1);

namespace App\Listeners\Media;

use App\Services\Media\PhotoMetadataStripper;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;

/**
 * Every new ad or chat photo, whichever client sent it, has its metadata
 * checked as soon as the file is stored and stripped on the queue.
 */
class CheckUploadedPhotoMetadata
{
    public function __construct(
        private readonly PhotoMetadataStripper $stripper,
    ) {}

    public function handle(MediaHasBeenAddedEvent $event): void
    {
        $this->stripper->afterUpload($event->media);
    }
}
