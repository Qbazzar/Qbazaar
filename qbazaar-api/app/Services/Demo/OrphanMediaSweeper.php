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

    /** @return array{directories: int, files: int, bytes: int} */
    public function measure(string $disk): array
    {
        $totals = ['directories' => 0, 'files' => 0, 'bytes' => 0];
        $storage = Storage::disk($disk);

        foreach ($this->orphans($disk) as $directory) {
            $totals['directories']++;

            foreach ($storage->allFiles($directory) as $file) {
                $totals['files']++;
                $totals['bytes'] += (int) $storage->size($file);
            }
        }

        return $totals;
    }

    /** @return array{directories: int, files: int, bytes: int} what was removed */
    public function sweep(string $disk): array
    {
        $totals = $this->measure($disk);

        foreach ($this->orphans($disk) as $directory) {
            Storage::disk($disk)->deleteDirectory($directory);
        }

        return $totals;
    }
}
