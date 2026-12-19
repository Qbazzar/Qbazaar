<?php

declare(strict_types=1);

namespace App\Services\Demo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes media directories whose row is gone. The library stores a file at
 * "{prefix/}{media id}/..." (default path generator), so only top-level
 * directories under that prefix with an all-digit name are ever looked at;
 * anything else in the bucket (backups, static files, loose files) is left
 * alone. A directory is orphaned when no media row has that id. Ids above the
 * highest row id are skipped, since an upload may still be being written.
 */
class OrphanMediaSweeper
{
    private const int LOOKUP_CHUNK = 500;

    /** @return list<string> */
    public function disks(): array
    {
        $configured = [
            (string) config('media-library.disk_name'),
            (string) config('qbazaar.uploads.public_disk'),
            (string) config('qbazaar.wallet.proof_disk'),
        ];
        $used = DB::table('media')->distinct()->pluck('disk')->all();
        $conversions = DB::table('media')->whereNotNull('conversions_disk')->distinct()->pluck('conversions_disk')->all();

        return array_values(array_filter(array_unique([...$configured, ...$used, ...$conversions])));
    }

    /** @return array{driver: string, bucket: string|null} */
    public function describe(string $disk): array
    {
        $driver = (string) config("filesystems.disks.{$disk}.driver");
        $bucket = config("filesystems.disks.{$disk}.bucket");

        return ['driver' => $driver, 'bucket' => $driver === 's3' && is_string($bucket) ? $bucket : null];
    }

    /**
     * @return list<string> directory paths of orphaned media on the disk
     */
    public function orphans(string $disk): array
    {
        $prefix = trim((string) config('media-library.prefix', ''), '/');
        $maxId = (int) DB::table('media')->max('id');
        $candidates = [];

        foreach (Storage::disk($disk)->directories($prefix) as $directory) {
            $name = basename($directory);

            if (ctype_digit($name) && (int) $name <= $maxId) {
                $candidates[$name] = $directory;
            }
        }

        $orphans = [];

        foreach (array_chunk(array_keys($candidates), self::LOOKUP_CHUNK) as $names) {
            $live = DB::table('media')->whereIn('id', $names)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();

            foreach (array_diff(array_map('strval', $names), $live) as $name) {
                $orphans[] = $candidates[$name];
            }
        }

        return $orphans;
    }

    /** @return array{directories: int, files: int, bytes: int} what a sweep would remove */
    public function report(string $disk): array
    {
        return $this->sizeOf($disk, $this->orphans($disk));
    }

    /**
     * Deletes the orphans, then lists the disk again so the totals are what
     * really went and `remaining` is what could not be removed.
     *
     * @return array{directories: int, files: int, bytes: int, remaining: int}
     */
    public function sweep(string $disk): array
    {
        $found = $this->orphans($disk);
        $before = $this->sizeOf($disk, $found);

        foreach ($found as $directory) {
            Storage::disk($disk)->deleteDirectory($directory);
        }

        $left = $this->sizeOf($disk, $this->orphans($disk));

        return [
            'directories' => $before['directories'] - $left['directories'],
            'files' => $before['files'] - $left['files'],
            'bytes' => $before['bytes'] - $left['bytes'],
            'remaining' => $left['directories'],
        ];
    }

    /**
     * @param list<string> $directories
     * @return array{directories: int, files: int, bytes: int}
     */
    private function sizeOf(string $disk, array $directories): array
    {
        $totals = ['directories' => count($directories), 'files' => 0, 'bytes' => 0];
        $storage = Storage::disk($disk);

        foreach ($directories as $directory) {
            foreach ($storage->allFiles($directory) as $file) {
                $totals['files']++;
                $totals['bytes'] += (int) $storage->size($file);
            }
        }

        return $totals;
    }
}
