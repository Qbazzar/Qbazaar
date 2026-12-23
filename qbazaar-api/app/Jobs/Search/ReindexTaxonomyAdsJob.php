<?php

declare(strict_types=1);

namespace App\Jobs\Search;

use App\Enums\QueueName;
use App\Models\Ad;
use App\Services\Catalog\Taxonomy\TaxonomyKind;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;

/**
 * A category or location was moved or got a new slug: sends the ads filed under
 * it or below it to the search index again, so their stored ancestor paths
 * and slug follow the change. Dispatched after the commit that saved the node.
 *
 * One waiting job per node: repeated saves share it. The lock is released when
 * the job starts, so a change made during a run still queues the next one.
 */
class ReindexTaxonomyAdsJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    private const int CHUNK = 500;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public int $timeout = 120;

    public int $uniqueFor = 300;

    public function __construct(
        public readonly TaxonomyKind $kind,
        public readonly string $nodeId,
    ) {
        $this->onQueue(QueueName::SEARCH);
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return $this->kind->value . ':' . $this->nodeId;
    }

    public function handle(): void
    {
        $subtree = $this->kind->hierarchy()->descendantsOf($this->nodeId);

        Ad::query()
            ->whereIn($this->kind->foreignKey(), $subtree)
            ->chunkById(self::CHUNK, function (Collection $ads): void {
                $indexable = $ads->filter(fn (Ad $ad): bool => $ad->shouldBeSearchable());

                $indexable->first()?->queueMakeSearchable($indexable);
            });
    }
}
