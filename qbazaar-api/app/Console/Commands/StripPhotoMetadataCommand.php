<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\QueueName;
use App\Jobs\Media\StripPhotoMetadataJob;
use App\Services\Media\PhotoMetadata;
use Illuminate\Console\Command;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Owner action, run once after the API that strips photo metadata is
 * deployed: every ad and chat photo stored before then is checked, and
 * re-encoded when it carries metadata, on the low queue. Until a photo is
 * done the API serves its conversions in place of the original.
 */
class StripPhotoMetadataCommand extends Command
{
    protected $signature = 'media:strip-metadata
        {--per-minute=30 : At most this many photos start per minute}
        {--chunk=500 : Media rows loaded per query}
        {--dry-run : Count the photos without queueing anything}';

    protected $description = 'Queue the metadata strip of ad and chat photo originals stored before it existed. Safe to stop and re-run: only photos not checked yet are queued, once each.';

    public function handle(): int
    {
        $perMinute = max(1, (int) $this->option('per-minute'));
        $chunkSize = max(1, (int) $this->option('chunk'));
        $dryRun = (bool) $this->option('dry-run');

        $queued = 0;

        Media::query()
            ->select(['id'])
            ->whereIn('collection_name', PhotoMetadata::COLLECTIONS)
            ->whereNull(PhotoMetadata::COLUMN)
            ->chunkById($chunkSize, function ($chunk) use ($perMinute, $dryRun, &$queued): void {
                /** @var Media $media */
                foreach ($chunk as $media) {
                    if (! $dryRun) {
                        // Spread over time so the single low-queue worker stays mostly idle.
                        StripPhotoMetadataJob::dispatch((int) $media->getKey(), QueueName::LOW)
                            ->delay(now()->addSeconds(intdiv($queued * 60, $perMinute)));
                    }
                    $queued++;
                }
            });

        $this->table(['Ad and chat photos', 'Count'], [
            [$dryRun ? 'Would queue' : 'Queued', $queued],
        ]);

        if (! $dryRun && $queued > 0) {
            $this->info(sprintf(
                'Queued on "%s"; the last photo starts in about %d minute(s).',
                QueueName::LOW->value,
                (int) ceil($queued / $perMinute),
            ));
        }

        return self::SUCCESS;
    }
}
