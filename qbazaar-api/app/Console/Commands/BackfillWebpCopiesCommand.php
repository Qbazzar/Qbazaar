<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\QueueName;
use App\Enums\WebpConversion;
use App\Jobs\Media\GenerateWebpCopiesJob;
use App\Models\Ad;
use Illuminate\Bus\UniqueLock;
use Illuminate\Console\Command;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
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

    public function handle(Dispatcher $bus, CacheRepository $cache): int
    {
        $perMinute = max(1, (int) $this->option('per-minute'));
        $chunkSize = max(1, (int) $this->option('chunk'));
        $dryRun = (bool) $this->option('dry-run');
        $uniqueLock = new UniqueLock($cache);

        $scanned = 0;
        $missing = 0;
        $queued = 0;

        Media::query()
            ->select(['id', 'generated_conversions'])
            ->where('model_type', (new Ad)->getMorphClass())
            ->where('collection_name', 'images')
            ->chunkById($chunkSize, function ($chunk) use ($bus, $uniqueLock, $perMinute, $dryRun, &$scanned, &$missing, &$queued): void {
                /** @var Media $media */
                foreach ($chunk as $media) {
                    $scanned++;
                    if (WebpConversion::missingFor($media) === []) {
                        continue;
                    }
                    $missing++;

                    // The unique lock is taken here instead of inside dispatch(), which drops
                    // a photo still waiting from an earlier run silently: such a photo must
                    // take no place in the spacing or the count. The job holds only an id,
                    // so the lock context dispatch() adds for missing models is not needed.
                    $job = new GenerateWebpCopiesJob((int) $media->getKey());
                    if ($dryRun || ! $uniqueLock->acquire($job)) {
                        continue;
                    }

                    // Spread over time so the single low-queue worker stays mostly idle.
                    $bus->dispatch($job->delay(now()->addSeconds(intdiv($queued * 60, $perMinute))));
                    $queued++;
                }
            });

        $outcome = $dryRun
            ? [['Would queue', $missing]]
            : [['Still waiting from an earlier run', $missing - $queued], ['Queued', $queued]];

        $this->table(['Ad photos', 'Count'], [
            ['Scanned', $scanned],
            ['Already have every WebP copy', $scanned - $missing],
            ...$outcome,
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
