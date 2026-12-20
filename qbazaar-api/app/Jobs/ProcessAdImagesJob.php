<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\QueueName;
use App\Jobs\Ads\ModerateAdJob;
use App\Models\Ad;
use App\Services\Media\AdImageProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Post-upload pipeline for ad images. MediaLibrary renders the size
 * conversions in its own queued jobs; this one runs {@see AdImageProcessor}
 * on each new photo and touches the parent ads so cache consumers see the
 * change. AttachAdImagesAction chains {@see ModerateAdJob} after it, so an
 * ad waiting for review is re-checked once its hashes exist.
 *
 * Each image is processed on its own so one bad file never poisons the
 * batch. A failure is retried with the backoff below; on the last attempt
 * it is recorded on the media (`processing_failed`) and logged, and the job
 * ends so the ad still reaches moderation with the fields left null.
 */
class ProcessAdImagesJob implements ShouldQueue
{
    use Queueable;

    // Recomputing the hashes and re-shrinking the original yield the same
    // result, so a retry is harmless.
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public int $timeout = 180;

    /**
     * @param list<string> $mediaIds
     */
    public function __construct(
        public readonly array $mediaIds,
    ) {
        $this->onQueue(QueueName::MEDIA);
        $this->afterCommit();
    }

    public function handle(AdImageProcessor $processor): void
    {
        if ($this->mediaIds === []) {
            return;
        }

        /** @var Collection<int, Media> $mediaItems */
        $mediaItems = Media::query()->whereIn('id', $this->mediaIds)->get();

        $adIdsTouched = [];
        $failures = [];

        foreach ($mediaItems as $media) {
            try {
                if (! $processor->process($media)) {
                    Log::warning('ProcessAdImagesJob: media file missing', [
                        'media_id' => $media->getKey(),
                        'disk' => $media->disk,
                    ]);

                    continue;
                }

                if ($media->model_type === Ad::class && is_string($media->model_id)) {
                    $adIdsTouched[$media->model_id] = true;
                }
            } catch (Throwable $e) {
                $failures[] = [$media, $e];
            }
        }

        if ($adIdsTouched !== []) {
            Ad::query()->whereIn('id', array_keys($adIdsTouched))->update(['updated_at' => now()]);
        }

        $this->settleFailures($failures);
    }

    /**
     * @param list<array{0: Media, 1: Throwable}> $failures
     */
    private function settleFailures(array $failures): void
    {
        if ($failures === []) {
            return;
        }

        if ($this->attempts() < $this->tries) {
            throw $failures[0][1];
        }

        foreach ($failures as [$media, $error]) {
            $media->setCustomProperty('processing_failed', true)->save();
            Log::error('ProcessAdImagesJob: giving up on media', [
                'media_id' => $media->getKey(),
                'error' => $error->getMessage(),
            ]);
        }
    }
}
