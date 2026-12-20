<?php

declare(strict_types=1);

use App\Jobs\ProcessAdImagesJob;
use App\Models\Ad;
use App\Models\User;
use App\Services\Media\AdImageProcessor;
use App\Services\Media\BlurHashGeneratorService;
use App\Services\Media\PerceptualHashService;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    // Use real disk so getPath() resolves to an actual filesystem path that GD
    // can read. Storage::fake() swaps the disk root to a temp dir but still
    // writes real files — exactly what PerceptualHashService::hash() needs.
    Storage::fake('public');

    $this->seedReferenceData();

    // Wrap factory creation in withoutSyncingToSearch so the Ad model
    // observer does not attempt to push documents to Meilisearch
    // (Meilisearch is not running in the standard unit-test environment).
    Ad::withoutSyncingToSearch(function (): void {
        $this->seller = User::factory()->create();
    });
});

/**
 * Create a real 32×32 PNG in a system temp file and return its path.
 * tempnam() creates an extensionless stub; we append .png and unlink the
 * stub so the OS does not accumulate orphaned zero-byte files.
 */
function makeTempPng(string $prefix): string
{
    $image = imagecreatetruecolor(32, 32);
    assert($image !== false);
    $colour = imagecolorallocate($image, 30, 120, 220);
    assert($colour !== false);
    imagefill($image, 0, 0, $colour);

    $stub = tempnam(sys_get_temp_dir(), $prefix);
    assert($stub !== false);
    unlink($stub);

    $path = $stub . '.png';
    imagepng($image, $path);
    imagedestroy($image);

    return $path;
}

it('populates phash on media after the job runs', function (): void {
    /** @var Ad $ad */
    $ad = Ad::withoutSyncingToSearch(fn () => $this->makeAd($this->seller));

    $tmpPath = makeTempPng('phash_test_');

    /** @var Media $media */
    $media = $ad->addMedia($tmpPath)
        ->usingFileName('test.png')
        ->toMediaCollection('images');

    (new ProcessAdImagesJob([(string) $media->getKey()]))->handle(app(AdImageProcessor::class));

    $fresh = $media->fresh();
    assert($fresh !== null);

    expect($fresh->phash)->toMatch('/^[0-9a-f]{16}$/')
        ->and($fresh->phash_int)->toBe(app(PerceptualHashService::class)->toInteger($fresh->phash))
        ->and($fresh->getCustomProperty('width'))->toBe(32)
        ->and($fresh->getCustomProperty('height'))->toBe(32);
    expect($fresh->getCustomProperty('blurhash'))->not->toBe(BlurHashGeneratorService::PLACEHOLDER);
});

it('completes without throwing when the media file is missing and leaves phash null', function (): void {
    /** @var Ad $ad */
    $ad = Ad::withoutSyncingToSearch(fn () => $this->makeAd($this->seller));

    $tmpPath = makeTempPng('phash_missing_');

    /** @var Media $media */
    $media = $ad->addMedia($tmpPath)
        ->usingFileName('missing.png')
        ->toMediaCollection('images');

    // Delete just this media file so getPath() points to a non-existent path.
    // This mirrors the blurhash graceful-degradation contract: the job must
    // complete without throwing, and phash stays null.
    Storage::disk('public')->delete($media->getPathRelativeToRoot());

    expect(fn () => (new ProcessAdImagesJob([(string) $media->getKey()]))->handle(app(AdImageProcessor::class)))->not->toThrow(Throwable::class);

    $fresh = $media->fresh();
    assert($fresh !== null);

    expect($fresh->phash)->toBeNull();
});

it('downscales an original above the configured longest side and records the new size', function (): void {
    config(['qbazaar.uploads.original_max_side_px' => 16]);

    /** @var Ad $ad */
    $ad = Ad::withoutSyncingToSearch(fn () => $this->makeAd($this->seller));

    /** @var Media $media */
    $media = $ad->addMedia(makeTempPng('downscale_test_'))
        ->usingFileName('test.png')
        ->toMediaCollection('images');

    (new ProcessAdImagesJob([(string) $media->getKey()]))->handle(app(AdImageProcessor::class));

    $fresh = $media->fresh();
    assert($fresh !== null);
    $stored = getimagesize($fresh->getPath());

    expect($stored)->not->toBeFalse()
        ->and([$stored[0], $stored[1]])->toBe([16, 16])
        ->and($fresh->size)->toBe(filesize($fresh->getPath()))
        ->and($fresh->getCustomProperty('width'))->toBe(16)
        ->and($fresh->phash)->toMatch('/^[0-9a-f]{16}$/');
});

function failingProcessor(): AdImageProcessor
{
    $processor = Mockery::mock(AdImageProcessor::class);
    $processor->shouldReceive('process')->andThrow(new RuntimeException('corrupt image'));

    return $processor;
}

function jobOnAttempt(Media $media, int $attempt): ProcessAdImagesJob
{
    $queueJob = Mockery::mock(QueueJob::class);
    $queueJob->shouldReceive('attempts')->andReturn($attempt);

    $job = new ProcessAdImagesJob([(string) $media->getKey()]);
    $job->setJob($queueJob);

    return $job;
}

it('rethrows a processing failure so the queue retries it', function (): void {
    $ad = Ad::withoutSyncingToSearch(fn () => $this->makeAd($this->seller));
    $media = $ad->addMedia(makeTempPng('retry_test_'))->usingFileName('test.png')->toMediaCollection('images');

    expect(fn () => jobOnAttempt($media, 1)->handle(failingProcessor()))->toThrow(RuntimeException::class);

    expect($media->fresh()?->getCustomProperty('processing_failed'))->toBeNull();
});

it('records a failure on the last attempt and lets the chain go on', function (): void {
    $ad = Ad::withoutSyncingToSearch(fn () => $this->makeAd($this->seller));
    $media = $ad->addMedia(makeTempPng('final_test_'))->usingFileName('test.png')->toMediaCollection('images');

    jobOnAttempt($media, 3)->handle(failingProcessor());

    expect($media->fresh()?->getCustomProperty('processing_failed'))->toBeTrue();
});
