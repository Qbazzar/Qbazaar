<?php

declare(strict_types=1);

use App\Enums\WebpConversion;
use App\Http\Resources\Api\V1\Media\MediaResource;
use App\Jobs\Media\GenerateWebpCopiesJob;
use App\Models\Ad;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\Conversions\FileManipulator;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    $this->freezeTime();

    Storage::fake('public');
    Storage::fake('r2_public');

    config([
        'media-library.disk_name' => 'public',
        'qbazaar.uploads.public_disk' => 'r2_public',
    ]);

    $this->seedReferenceData();

    Ad::withoutSyncingToSearch(function (): void {
        $this->seller = User::factory()->create();
    });

    $this->makeAdWithPhoto = function (): Media {
        /** @var Ad $ad */
        $ad = Ad::withoutSyncingToSearch(fn (): Ad => $this->makeAd($this->seller));

        return $ad->addMedia(makeWebpTestJpeg())
            ->usingFileName('photo.jpg')
            ->toMediaCollection('images');
    };

    // A photo uploaded before the WebP copies existed: its JPEG sizes only.
    $this->withoutWebpCopies = function (Media $media): Media {
        $generated = $media->refresh()->getGeneratedConversions()->toArray();
        foreach (WebpConversion::cases() as $copy) {
            Storage::disk('r2_public')->delete($media->getPathRelativeToRoot($copy->value));
            unset($generated[$copy->value]);
        }
        $media->generated_conversions = $generated;
        $media->save();

        return $media->refresh();
    };
});

/** A 1200×800 JPEG, so the medium and large boxes both shrink it. */
function makeWebpTestJpeg(): string
{
    $image = imagecreatetruecolor(1200, 800);
    assert($image !== false);
    $colour = imagecolorallocate($image, 243, 128, 87);
    assert($colour !== false);
    imagefilledrectangle($image, 0, 0, 599, 799, $colour);

    $stub = tempnam(sys_get_temp_dir(), 'webp_copies_test_');
    assert($stub !== false);
    unlink($stub);

    $path = $stub . '.jpg';
    imagejpeg($image, $path);
    imagedestroy($image);

    return $path;
}

it('renders a WebP copy of every JPEG size, in the same box', function (): void {
    $media = ($this->makeAdWithPhoto)()->refresh();
    $disk = Storage::disk('r2_public');

    foreach (WebpConversion::cases() as $copy) {
        expect($media->hasGeneratedConversion($copy->value))->toBeTrue();

        $webp = getimagesizefromstring((string) $disk->get($media->getPathRelativeToRoot($copy->value)));
        $jpeg = getimagesizefromstring((string) $disk->get($media->getPathRelativeToRoot($copy->size())));

        expect($webp)->not->toBeFalse()
            ->and($webp['mime'])->toBe('image/webp')
            ->and([$webp[0], $webp[1]])->toBe([$jpeg[0], $jpeg[1]]);
    }

    expect($media->getPathRelativeToRoot(WebpConversion::MEDIUM->value))->toEndWith('-medium_webp.webp');
});

it('lists the WebP copies next to the unchanged JPEG sizes', function (): void {
    $media = ($this->makeAdWithPhoto)()->refresh();
    config(['qbazaar.uploads.cdn_url' => 'https://cdn.example.test']);

    $payload = (new MediaResource($media))->withoutOriginal()->toArray(request());

    expect($payload['sizes'])->toHaveKeys(['thumbnail', 'medium', 'large', 'original_webp'])
        ->and($payload['sizes']['medium'])->toEndWith('-medium.jpg')
        ->and($payload['webp'])->toBe([
            'thumbnail' => 'https://cdn.example.test/' . $media->getPathRelativeToRoot('thumbnail_webp'),
            'medium' => 'https://cdn.example.test/' . $media->getPathRelativeToRoot('medium_webp'),
            'large' => 'https://cdn.example.test/' . $media->getPathRelativeToRoot('large_webp'),
        ]);
});

it('lists a WebP copy as null until it is generated, keeping the JPEG sizes', function (): void {
    $media = ($this->withoutWebpCopies)(($this->makeAdWithPhoto)());

    $payload = (new MediaResource($media))->withoutOriginal()->toArray(request());

    expect($payload['webp'])->toBe(['thumbnail' => null, 'medium' => null, 'large' => null])
        ->and($payload['sizes']['medium'])->not->toContain('signature=');
});

it('queues the photos missing a WebP copy on the low queue, spread over time', function (): void {
    $done = ($this->makeAdWithPhoto)();
    $ad = Ad::withoutSyncingToSearch(fn (): Ad => $this->makeAd($this->seller));
    $this->attachImageRows($ad, 3);
    Queue::fake();

    $this->artisan('media:backfill-webp', ['--per-minute' => 2])->assertSuccessful();

    $old = Media::query()->whereKeyNot($done->getKey())->orderBy('id')->pluck('id')->all();
    expect($old)->toHaveCount(3);

    Queue::assertPushedOn('low', GenerateWebpCopiesJob::class);
    Queue::assertPushed(GenerateWebpCopiesJob::class, 3);
    Queue::assertNotPushed(GenerateWebpCopiesJob::class, fn (GenerateWebpCopiesJob $job): bool => $job->mediaId === $done->getKey());

    $delays = [];
    Queue::assertPushed(GenerateWebpCopiesJob::class, function (GenerateWebpCopiesJob $job) use (&$delays): bool {
        $delays[$job->mediaId] = now()->diffInSeconds($job->delay);

        return true;
    });
    expect(array_map(static fn (int $id): float => $delays[$id], $old))->toEqual([0, 30, 60]);
});

it('never queues the same photo twice and queues nothing on a dry run', function (): void {
    $ad = Ad::withoutSyncingToSearch(fn (): Ad => $this->makeAd($this->seller));
    $this->attachImageRows($ad, 2);
    Queue::fake();

    $this->artisan('media:backfill-webp', ['--dry-run' => true])->assertSuccessful();
    Queue::assertNothingPushed();

    $this->artisan('media:backfill-webp')->assertSuccessful();
    $this->artisan('media:backfill-webp')->assertSuccessful();

    Queue::assertPushed(GenerateWebpCopiesJob::class, 2);
});

it('counts and spaces only the photos a re-run really queues', function (): void {
    $ad = Ad::withoutSyncingToSearch(fn (): Ad => $this->makeAd($this->seller));
    $this->attachImageRows($ad, 2);
    Queue::fake();

    $this->artisan('media:backfill-webp', ['--per-minute' => 2])->assertSuccessful();

    $later = Ad::withoutSyncingToSearch(fn (): Ad => $this->makeAd($this->seller));
    $this->attachImageRows($later, 1);
    $newest = (int) Media::query()->max('id');

    $this->artisan('media:backfill-webp', ['--per-minute' => 2])
        ->expectsTable(['Ad photos', 'Count'], [
            ['Scanned', 3],
            ['Already have every WebP copy', 0],
            ['Still waiting from an earlier run', 2],
            ['Queued', 1],
        ])
        ->expectsOutput('Queued on "low"; the last photo starts in about 1 minute(s).')
        ->assertSuccessful();

    Queue::assertPushed(GenerateWebpCopiesJob::class, 3);
    Queue::assertPushed(
        GenerateWebpCopiesJob::class,
        fn (GenerateWebpCopiesJob $job): bool => $job->mediaId === $newest && now()->diffInSeconds($job->delay) === 0.0,
    );
});

it('leaves photos of other models and collections alone', function (): void {
    $this->seller->addMedia(makeWebpTestJpeg())->usingFileName('avatar.jpg')->toMediaCollection('avatar');
    Queue::fake();

    $this->artisan('media:backfill-webp')->assertSuccessful();

    Queue::assertNothingPushed();
});

it('renders only the missing copies of a photo', function (): void {
    $media = ($this->withoutWebpCopies)(($this->makeAdWithPhoto)());
    $disk = Storage::disk('r2_public');
    $mediumJpeg = (string) $disk->get($media->getPathRelativeToRoot('medium'));

    app()->call([new GenerateWebpCopiesJob((int) $media->getKey()), 'handle']);

    $media->refresh();
    foreach (WebpConversion::cases() as $copy) {
        expect($media->hasGeneratedConversion($copy->value))->toBeTrue();
        $disk->assertExists($media->getPathRelativeToRoot($copy->value));
    }
    expect(WebpConversion::missingFor($media))->toBe([])
        ->and((string) $disk->get($media->getPathRelativeToRoot('medium')))->toBe($mediumJpeg);
});

it('does nothing for a photo that already has every copy, or no longer exists', function (): void {
    $media = ($this->makeAdWithPhoto)();
    $this->mock(FileManipulator::class)->shouldNotReceive('performConversions');

    app()->call([new GenerateWebpCopiesJob((int) $media->getKey()), 'handle']);
    app()->call([new GenerateWebpCopiesJob(999_999), 'handle']);

    expect(WebpConversion::missingFor($media->refresh()))->toBe([]);
});
