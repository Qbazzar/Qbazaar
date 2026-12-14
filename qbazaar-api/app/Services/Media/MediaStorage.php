<?php

declare(strict_types=1);

namespace App\Services\Media;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\MediaLibrary\MediaCollections\Filesystem;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Where a media file lives and how clients reach it, independent of whether
 * the disk is local or Cloudflare R2.
 */
class MediaStorage
{
    // Longer than any media job's timeout, so a killed job frees the file.
    private const int REWRITE_LOCK_SECONDS = 330;

    private const int REWRITE_LOCK_WAIT_SECONDS = 120;

    public function isLocal(Media $media): bool
    {
        return config("filesystems.disks.{$media->disk}.driver") === 'local';
    }

    public function conversionsAreLocal(Media $media): bool
    {
        return config("filesystems.disks.{$media->conversions_disk}.driver") === 'local';
    }

    /**
     * Expiring API link to the original file. Originals may sit on a private
     * disk, so this is the only URL clients get for them.
     */
    public function signedOriginalUrl(Media $media): string
    {
        return URL::temporarySignedRoute(
            'api.v1.media.original',
            $this->signedUrlExpiry(),
            ['media' => $media->getKey()],
        );
    }

    /**
     * Expiring API link to a conversion kept on a private disk, falling back
     * to the signed original while the conversion is still queued.
     */
    public function signedConversionUrl(Media $media, string $conversion): string
    {
        if (! $media->hasGeneratedConversion($conversion)) {
            return $this->signedOriginalUrl($media);
        }

        return URL::temporarySignedRoute(
            'api.v1.media.conversion',
            $this->signedUrlExpiry(),
            ['media' => $media->getKey(), 'conversion' => $conversion],
        );
    }

    /**
     * Whether the link {@see signedConversionUrl()} hands out for this
     * conversion can be opened yet: the conversion exists, or the original
     * it falls back to is stripped of camera metadata. The same rule
     * MediaOriginalController applies before it answers 404.
     */
    public function isConversionServable(Media $media, string $conversion): bool
    {
        return $media->hasGeneratedConversion($conversion) || PhotoMetadata::isStripped($media);
    }

    public function presignedOriginalUrl(Media $media): string
    {
        return $media->getTemporaryUrl(
            now()->addMinutes((int) config('qbazaar.uploads.original_redirect_ttl_minutes')),
        );
    }

    /**
     * Public conversion URL, from `qbazaar.uploads.cdn_url` when set. Falls
     * back to the signed original while the conversion is still pending,
     * never to the raw original URL, which is unreachable on a private disk.
     */
    public function conversionUrl(Media $media, string $conversion): string
    {
        if (! $media->hasGeneratedConversion($conversion)) {
            return $this->signedOriginalUrl($media);
        }

        $cdnUrl = (string) config('qbazaar.uploads.cdn_url');

        return $cdnUrl === ''
            ? $media->getUrl($conversion)
            : rtrim($cdnUrl, '/') . '/' . $media->getPathRelativeToRoot($conversion);
    }

    /**
     * Writes a reworked local copy back as the original. On a local disk the
     * path from withLocalCopy() already is the original, so only remote
     * disks need an upload.
     */
    public function storeOriginal(Media $media, string $localPath): void
    {
        if (! $this->isLocal($media)) {
            app(Filesystem::class)->copyToMediaLibrary($localPath, $media, null, $media->file_name);
        }
    }

    /**
     * Runs $callback while no other job rewrites the same original: the ad
     * photo downscale and the metadata strip both replace the file.
     *
     * @template TResult
     *
     * @param callable(): TResult $callback
     * @return TResult
     */
    public function whileRewritingOriginal(Media $media, callable $callback): mixed
    {
        /** @var TResult $result */
        $result = Cache::lock('media:original:' . $media->getKey(), self::REWRITE_LOCK_SECONDS)
            ->block(self::REWRITE_LOCK_WAIT_SECONDS, $callback);

        return $result;
    }

    /**
     * Rounded up to the next full hour, so every response within that hour
     * carries the same URL and browsers and the CDN can reuse it.
     */
    private function signedUrlExpiry(): CarbonInterface
    {
        return now()->startOfHour()->addHours((int) config('qbazaar.uploads.original_url_ttl_hours') + 1);
    }

    /**
     * Runs $callback with a readable local path to the original, downloading
     * a temporary copy when the disk is remote. Returns null when the file
     * does not exist.
     *
     * @template TResult
     *
     * @param callable(string): TResult $callback
     * @return TResult|null
     */
    public function withLocalCopy(Media $media, callable $callback): mixed
    {
        if ($this->isLocal($media)) {
            $path = $media->getPath();

            return is_file($path) ? $callback($path) : null;
        }

        $stream = Storage::disk($media->disk)->readStream($media->getPathRelativeToRoot());

        if (! is_resource($stream)) {
            return null;
        }

        $temporaryPath = (string) tempnam(sys_get_temp_dir(), 'media_');

        try {
            file_put_contents($temporaryPath, $stream);

            return $callback($temporaryPath);
        } finally {
            fclose($stream);
            @unlink($temporaryPath);
        }
    }
}
