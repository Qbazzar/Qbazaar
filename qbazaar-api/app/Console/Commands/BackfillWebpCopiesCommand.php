<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\QueueName;
use App\Enums\WebpConversion;
use App\Jobs\Media\GenerateWebpCopiesJob;
use App\Models\Ad;
use Illuminate\Console\Command;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Owner action, run once after the API with the WebP copies is deployed, and
 * only when the owner approves it: every ad photo uploaded before then gets
 * its copies on the low queue. New uploads get them with their other sizes.
 */
class BackfillWebpCopiesCommand extends Command
{
    protected $signature = 'media:backfill-webp
        {--per-minute=30 : At most this many photos start converting per minute}
        {--chunk=500 : Media rows loaded per query}
        {--dry-run : Count the photos without queueing anything}';

    protected $description = 'Queue the WebP copies of ad photos uploaded before they existed. Safe to stop and re-run: only photos still missing a copy are queued, once each.';

    public function handle(): int
    {
        $perMinute = max(1, (int) $this->option('per-minute'));
        $chunkSize = max(1, (int) $this->option('chunk'));
        $dryRun = (bool) $this->option('dry-run');

        $scanned = 0;
        $queued = 0;

        Media::query()
            ->select(['id', 'generated_conversions'])
            ->where('model_type', (new Ad)->getMorphClass())
            ->where('collection_name', 'images')
            ->chunkById($chunkSize, function ($chunk) use ($perMinute, $dryRun, &$scanned, &$queued): void {
                /** @var Media $media */
                foreach ($chunk as $media) {
                    $scanned++;
                    if (WebpConversion::missingFor($media) === []) {
                        continue;
                    }

                    if (! $dryRun) {
                        // Spread over time so the single low-queue worker stays mostly idle.
                        GenerateWebpCopiesJob::dispatch((int) $media->getKey())
                            ->delay(now()->addSeconds(intdiv($queued * 60, $perMinute)));
                    }
                    $queued++;
                }
            });

        $this->table(['Ad photos', 'Count'], [
            ['Scanned', $scanned],
            ['Already have every WebP copy', $scanned - $queued],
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
