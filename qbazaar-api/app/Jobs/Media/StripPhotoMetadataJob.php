<?php

declare(strict_types=1);

namespace App\Jobs\Media;

use App\Enums\QueueName;
use App\Services\Media\PhotoMetadataStripper;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Re-encodes one ad or chat photo original without its metadata
 * ({@see PhotoMetadataStripper}). Uploads queue it on the media queue;
 * `media:strip-metadata` queues the photos stored before on the low queue.
 * Unique per photo while queued, so an upload and the backfill never both
 * run it.
 */
class StripPhotoMetadataJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    // A stripped original is marked and skipped, so a retry is harmless.
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $timeout = 300;

    // A lost job frees its photo for the next backfill run after an hour.
    public int $uniqueFor = 3_600;

    public function __construct(
        public readonly int $mediaId,
        QueueName $queue = QueueName::MEDIA,
    ) {
        $this->onQueue($queue);
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->mediaId;
    }

    public function handle(PhotoMetadataStripper $stripper): void
    {
        $media = Media::query()->find($this->mediaId);

        if ($media === null) {
            return;
        }

        $outcome = $stripper->strip($media);

        if ($outcome->leavesOriginalWithheld()) {
            Log::warning('StripPhotoMetadataJob: original left withheld', [
                'media_id' => $this->mediaId,
                'outcome' => $outcome->value,
            ]);
        }
    }
}
