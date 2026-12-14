<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Media;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Media\MediaResource;
use App\Models\Message;
use App\Services\Media\MediaStorage;
use App\Services\Media\PhotoMetadata;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /api/v1/media/{media}/original — serve the original-resolution file.
 *
 * Exists purely as an expiry layer: ad images are public content, but the
 * API must not hand out permanent links to full-resolution originals
 * (hotlink / bulk-scrape protection). The `signed` middleware on the route
 * enforces the TTL baked into the URL by {@see MediaResource},
 * so this action only has to scope WHAT may be served: ad images
 * (collection `images`) and chat photos. Local files are streamed; files on
 * R2 get a redirect to a presigned URL that expires within minutes, so the
 * bucket itself can stay private.
 *
 * Until the original is known to carry no camera metadata
 * ({@see PhotoMetadata}) its largest ready conversion stands in, uncached,
 * and the route answers 404 while there is none yet.
 *
 * Decision: a signed URL issued before an ad is taken down stays valid until
 * it expires (max 24 h); acceptable for public ad images — revisit if
 * moderation takedown must be instant.
 *
 * @group Media
 */
class MediaOriginalController extends Controller
{
    /** Collection => conversions that may stand in for the original, largest first. */
    private const array STAND_INS = [
        'images' => ['original_webp', 'large', 'medium', 'thumbnail'],
        Message::IMAGE_COLLECTION => [Message::IMAGE_PREVIEW],
    ];

    public function __invoke(Media $media, MediaStorage $storage): Response
    {
        abort_unless(PhotoMetadata::covers($media), 404);

        if (! PhotoMetadata::isStripped($media)) {
            return $this->standIn($media, $storage);
        }

        if (! $storage->isLocal($media)) {
            return redirect()->away($storage->presignedOriginalUrl($media));
        }

        $path = $media->getPath();

        abort_unless(is_file($path), 404);

        return response()->file($path, ['Cache-Control' => 'private, max-age=3600']);
    }

    // Not MediaStorage::isConversionServable(): ad photos pick the largest of several stand-ins, chat photos only have the preview.
    private function standIn(Media $media, MediaStorage $storage): Response
    {
        $conversion = collect(self::STAND_INS[$media->collection_name] ?? [])
            ->first(static fn (string $name): bool => $media->hasGeneratedConversion($name));

        abort_if($conversion === null, 404);

        if (! $storage->conversionsAreLocal($media)) {
            return redirect()->away($media->getTemporaryUrl(
                now()->addMinutes((int) config('qbazaar.uploads.original_redirect_ttl_minutes')),
                $conversion,
            ));
        }

        $path = $media->getPath($conversion);

        abort_unless(is_file($path), 404);

        // The same link serves the original once it is stripped.
        return response()->file($path, ['Cache-Control' => 'no-store']);
    }
}
