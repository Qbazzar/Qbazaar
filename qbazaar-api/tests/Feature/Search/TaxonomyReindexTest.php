<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Jobs\Search\ReindexTaxonomyAdsJob;
use App\Models\Category;
use App\Models\User;
use App\Services\Catalog\Taxonomy\TaxonomyEditor;
use App\Services\Catalog\Taxonomy\TaxonomyKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Scout\Jobs\MakeSearchable;
use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    $this->seedReferenceData();
    $this->child = Category::query()->whereNotNull('parent_id')->firstOrFail();
});

it('queues a reindex of the ads below a category that moves or changes its slug', function (array $changes, bool $queued): void {
    Queue::fake();

    app(TaxonomyEditor::class)->update(User::factory()->create(), $this->child, $changes);

    $queued
        ? Queue::assertPushed(ReindexTaxonomyAdsJob::class, fn (ReindexTaxonomyAdsJob $job): bool => $job->nodeId === $this->child->id)
        : Queue::assertNotPushed(ReindexTaxonomyAdsJob::class);
})->with([
    'new parent' => [['parent_id' => null], true],
    'new slug' => [['slug' => 'renamed-slug'], true],
    'order only' => [['order' => 99], false],
]);

it('sends the active ads of the whole subtree to the index', function (): void {
    $seller = User::factory()->create();
    $active = $this->makeAd($seller, ['status' => AdStatus::ACTIVE->value, 'category_id' => $this->child->id]);
    $this->makeAd($seller, ['status' => AdStatus::DRAFT->value, 'category_id' => $this->child->id]);
    $parent = Category::query()->findOrFail($this->child->parent_id);

    config(['scout.queue' => true]);
    Queue::fake();

    (new ReindexTaxonomyAdsJob(TaxonomyKind::CATEGORY, $parent->id))->handle();

    Queue::assertPushed(MakeSearchable::class, function (MakeSearchable $job) use ($active): bool {
        return $job->models->pluck('id')->all() === [$active->id];
    });
});

it('keeps one waiting reindex per node however often it is dispatched', function (): void {
    Queue::fake();

    ReindexTaxonomyAdsJob::dispatch(TaxonomyKind::CATEGORY, $this->child->id);
    ReindexTaxonomyAdsJob::dispatch(TaxonomyKind::CATEGORY, $this->child->id);
    ReindexTaxonomyAdsJob::dispatch(TaxonomyKind::LOCATION, $this->child->id);

    Queue::assertPushed(ReindexTaxonomyAdsJob::class, 2);
});
