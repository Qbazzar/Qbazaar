<?php

declare(strict_types=1);

use App\Enums\QueueName;
use App\Events\Messaging\MessageSent;
use App\Http\Resources\Api\V1\Media\MediaResource;
use App\Jobs\Media\StripPhotoMetadataJob;
use App\Models\Ad;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Media\MediaStorage;
use App\Services\Media\OriginalImageDownscaler;
use App\Services\Media\PhotoMetadata;
use App\Services\Media\PhotoMetadataInspector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');

    $this->seedReferenceData();

    Ad::withoutSyncingToSearch(function (): void {
        $this->seller = User::factory()->phoneVerified()->create();
        $this->ad = $this->makeAd($this->seller);
    });

    $this->addAdPhoto = fn (string $path): Media => $this->ad->addMedia($path)
        ->usingFileName('photo.' . pathinfo($path, PATHINFO_EXTENSION))
        ->toMediaCollection('images');
});

/**
 * A 40×20 phone-style JPEG, left half red and right half blue, whose EXIF
 * says "rotate 90° clockwise to show" (Orientation 6) and holds a GPS
 * latitude. The EXIF segment comes first, as cameras write it.
 */
function stripTestPhoneJpeg(): string
{
    $image = imagecreatetruecolor(40, 20);
    assert($image !== false);
    imagefilledrectangle($image, 0, 0, 19, 19, (int) imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 20, 0, 39, 19, (int) imagecolorallocate($image, 0, 0, 255));

    ob_start();
    imagejpeg($image, null, 95);
    $jpeg = (string) ob_get_clean();
    imagedestroy($image);

    $path = stripTestTempPath('jpg');
    file_put_contents($path, substr($jpeg, 0, 2) . stripTestExifSegment() . substr($jpeg, 2));

    return $path;
}

/**
 * Little-endian TIFF: IFD0 holds Orientation 6 and a pointer to a GPS IFD
 * with latitude 25° 17' N.
 */
function stripTestExifSegment(): string
{
    $tiff = 'II' . pack('v', 42) . pack('V', 8);
    $ifd0 = pack('v', 2)
        . pack('vvVv', 0x0112, 3, 1, 6) . "\0\0"
        . pack('vvVV', 0x8825, 4, 1, 38)
        . pack('V', 0);
    $gps = pack('v', 2)
        . pack('vvV', 0x0001, 2, 2) . "N\0\0\0"
        . pack('vvVV', 0x0002, 5, 3, 68)
        . pack('V', 0);
    $payload = "Exif\0\0" . $tiff . $ifd0 . $gps . pack('V6', 25, 1, 17, 1, 0, 1);

    return "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;
}

function stripTestCleanPng(): string
{
    $image = imagecreatetruecolor(32, 32);
    assert($image !== false);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 160, 90));

    $path = stripTestTempPath('png');
    imagepng($image, $path);
    imagedestroy($image);

    return $path;
}

function stripTestTempPath(string $extension): string
{
    $stub = tempnam(sys_get_temp_dir(), 'strip_test_');
    assert($stub !== false);
    unlink($stub);

    return $stub . '.' . $extension;
}

/**
 * @return array{int, int, int}
 */
function stripTestColourAt(string $jpegBytes, int $x, int $y): array
{
    $image = imagecreatefromstring($jpegBytes);
    assert($image !== false);
    $rgb = imagecolorat($image, $x, $y);

    return [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
}

it('reads the test photo as carrying GPS data and a rotation', function (): void {
    $path = stripTestPhoneJpeg();
    $exif = @exif_read_data($path);

    expect($exif)->toBeArray()
        ->and($exif['Orientation'] ?? null)->toBe(6)
        ->and($exif)->toHaveKey('GPSLatitude')
        ->and(app(PhotoMetadataInspector::class)->isClean($path))->toBeFalse();
});

it('strips GPS and camera data from an uploaded photo and keeps it upright', function (): void {
    $media = ($this->addAdPhoto)(stripTestPhoneJpeg())->refresh();

    $stored = (string) Storage::disk('public')->get($media->getPathRelativeToRoot());
    $exif = @exif_read_data($media->getPath());
    $size = getimagesizefromstring($stored);

    expect(PhotoMetadata::isStripped($media))->toBeTrue()
        ->and(is_array($exif) ? array_intersect_key($exif, array_flip(['Orientation', 'GPSLatitude', 'GPSLatitudeRef'])) : [])->toBe([])
        ->and(app(PhotoMetadataInspector::class)->isClean($media->getPath()))->toBeTrue()
        ->and($size !== false ? [$size[0], $size[1]] : null)->toBe([20, 40])
        ->and($media->size)->toBe(strlen($stored));

    // Turned clockwise: the red left half is now on top, the blue on the bottom.
    [$topRed, , $topBlue] = stripTestColourAt($stored, 10, 5);
    [$bottomRed, , $bottomBlue] = stripTestColourAt($stored, 10, 34);
    expect($topRed)->toBeGreaterThan(200)->and($topBlue)->toBeLessThan(60)
        ->and($bottomBlue)->toBeGreaterThan(200)->and($bottomRed)->toBeLessThan(60);

    $url = (new MediaResource($media))->toArray(request())['url'];
    expect($url)->toContain('signature=');
    get($url)->assertOk();
});

it('withholds the original until the strip has run, then serves it', function (): void {
    Queue::fake();

    $media = ($this->addAdPhoto)(stripTestPhoneJpeg());

    Queue::assertPushed(StripPhotoMetadataJob::class, fn (StripPhotoMetadataJob $job): bool => $job->mediaId === (int) $media->getKey()
        && $job->queue === QueueName::MEDIA->value);

    $payload = (new MediaResource($media->refresh()))->toArray(request());
    expect(PhotoMetadata::isStripped($media))->toBeFalse()
        ->and($payload['url'])->toBeNull();

    // The size fallbacks lead to the original route, which has nothing to show yet.
    get($payload['sizes']['large'])->assertNotFound();

    app()->call([new StripPhotoMetadataJob((int) $media->getKey()), 'handle']);

    $url = (new MediaResource($media->refresh()))->toArray(request())['url'];
    expect($url)->toContain('signature=');
    get($url)->assertOk();
});

it('serves the largest conversion in place of an original not stripped yet', function (): void {
    Queue::fake([StripPhotoMetadataJob::class]);

    $media = ($this->addAdPhoto)(stripTestPhoneJpeg())->refresh();
    $signed = app(MediaStorage::class)->signedOriginalUrl($media);

    expect($media->hasGeneratedConversion('original_webp'))->toBeTrue();

    $response = get($signed)->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->baseResponse->getFile()->getPathname())->toBe($media->getPath('original_webp'));
});

it('marks a clean upload at once, without queueing a strip', function (): void {
    Queue::fake([StripPhotoMetadataJob::class]);

    $media = ($this->addAdPhoto)(stripTestCleanPng());

    Queue::assertNotPushed(StripPhotoMetadataJob::class);
    expect(PhotoMetadata::isStripped($media))->toBeTrue()
        ->and((new MediaResource($media))->toArray(request())['url'])->toContain('signature=');
});

it('only marks a clean photo when the strip runs, without re-encoding it', function (): void {
    Queue::fake([StripPhotoMetadataJob::class]);
    $media = ($this->addAdPhoto)(stripTestCleanPng());
    $media->forceFill([PhotoMetadata::COLUMN => null])->save();
    $before = (string) Storage::disk('public')->get($media->getPathRelativeToRoot());

    app()->call([new StripPhotoMetadataJob((int) $media->getKey()), 'handle']);

    expect(PhotoMetadata::isStripped($media->refresh()))->toBeTrue()
        ->and((string) Storage::disk('public')->get($media->getPathRelativeToRoot()))->toBe($before);
});

it('keeps a photo withheld and unmarked when the rewrite fails', function (): void {
    Queue::fake([StripPhotoMetadataJob::class]);
    $media = ($this->addAdPhoto)(stripTestPhoneJpeg());
    $media->forceFill([PhotoMetadata::COLUMN => null])->save();
    $before = (string) Storage::disk('public')->get($media->getPathRelativeToRoot());

    $this->mock(OriginalImageDownscaler::class)
        ->shouldReceive('rewrite')->once()->andReturnFalse();

    expect(fn () => app()->call([new StripPhotoMetadataJob((int) $media->getKey()), 'handle']))
        ->toThrow(RuntimeException::class);

    expect(PhotoMetadata::isStripped($media->refresh()))->toBeFalse()
        ->and((string) Storage::disk('public')->get($media->getPathRelativeToRoot()))->toBe($before);
});

it('withholds the original of a chat photo until it is stripped', function (): void {
    Queue::fake([StripPhotoMetadataJob::class]);
    Event::fake([MessageSent::class]);
    $buyer = User::factory()->phoneVerified()->create();
    $conversation = Conversation::query()->create([
        'ad_id' => $this->ad->id,
        'buyer_id' => $buyer->id,
        'seller_id' => $this->seller->id,
    ]);
    Sanctum::actingAs($buyer, ['*']);

    $photo = new UploadedFile(stripTestPhoneJpeg(), 'photo.jpg', 'image/jpeg', null, true);
    $response = post("/api/v1/conversations/{$conversation->id}/messages", ['type' => 'image', 'image' => $photo], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.media.original_url', null);

    $media = Message::query()->sole()->image();
    assert($media !== null);
    Queue::assertPushed(StripPhotoMetadataJob::class, fn (StripPhotoMetadataJob $job): bool => $job->mediaId === (int) $media->getKey());
    expect($response->json('data.media.url'))->toContain('signature=');

    app()->call([new StripPhotoMetadataJob((int) $media->getKey()), 'handle']);

    $exif = @exif_read_data($media->refresh()->getPath());
    expect(PhotoMetadata::isStripped($media))->toBeTrue()
        ->and(is_array($exif) ? array_intersect_key($exif, array_flip(['Orientation', 'GPSLatitude'])) : [])->toBe([]);
});

it('queues the strip of earlier photos on the low queue, gently and only once', function (): void {
    Queue::fake([StripPhotoMetadataJob::class]);
    $first = ($this->addAdPhoto)(stripTestCleanPng());
    $second = ($this->addAdPhoto)(stripTestCleanPng());
    $done = ($this->addAdPhoto)(stripTestCleanPng());
    Media::query()->whereKey([$first->getKey(), $second->getKey()])->update([PhotoMetadata::COLUMN => null]);

    $this->artisan('media:strip-metadata', ['--dry-run' => true])
        ->expectsTable(['Ad and chat photos', 'Count'], [['Would queue', 2]])
        ->assertSuccessful();
    Queue::assertNotPushed(StripPhotoMetadataJob::class);

    $this->artisan('media:strip-metadata', ['--per-minute' => 1])->assertSuccessful();

    Queue::assertPushed(StripPhotoMetadataJob::class, 2);
    Queue::assertPushed(StripPhotoMetadataJob::class, fn (StripPhotoMetadataJob $job): bool => $job->queue === QueueName::LOW->value
        && in_array($job->mediaId, [(int) $first->getKey(), (int) $second->getKey()], true));
    Queue::assertNotPushed(StripPhotoMetadataJob::class, fn (StripPhotoMetadataJob $job): bool => $job->mediaId === (int) $done->getKey());
});
