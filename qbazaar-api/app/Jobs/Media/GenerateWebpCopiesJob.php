<?php

declare(strict_types=1);

namespace App\Jobs\Media;

use App\Enums\QueueName;
use App\Enums\WebpConversion;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Spatie\MediaLibrary\Conversions\Conversion;
use Spatie\MediaLibrary\Conversions\ConversionCollection;
use Spatie\MediaLibrary\Conversions\FileManipulator;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Renders the WebP copies an ad photo uploaded before they existed is still
 * missing; queued by `media:backfill-webp`. It runs on the low queue so the
 * upload pipeline on the media queue never waits behind it, and it is unique
 * per photo while queued, so running the command again never doubles a job.
 */
class GenerateWebpCopiesJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    // The copies overwrite the same files, so a retry is harmless.
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $timeout = 300;

    // A lost job frees its photo for the next run after a day.
    public int $uniqueFor = 86_400;

    public function __construct(
        public readonly int $mediaId,
    ) {
        $this->onQueue(QueueName::LOW);
    }

    public function uniqueId(): string
    {
        return (string) $this->mediaId;
    }

    public function handle(FileManipulator $fileManipulator): void
    {
        $media = Media::query()->find($this->mediaId);
        if ($media === null) {
            return;
        }

        $missing = array_map(static fn (WebpConversion $copy): string => $copy->value, WebpConversion::missingFor($media));
        if ($missing === []) {
            return;
        }

        $conversions = ConversionCollection::createForMedia($media)
            ->filter(static fn (Conversion $conversion): bool => in_array($conversion->getName(), $missing, true));

        $fileManipulator->performConversions($conversions, $media);
    }
}
