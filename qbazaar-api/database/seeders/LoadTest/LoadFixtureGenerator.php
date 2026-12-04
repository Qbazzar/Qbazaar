<?php

declare(strict_types=1);

namespace Database\Seeders\LoadTest;

use App\Enums\AdStatus;
use Carbon\CarbonImmutable;
use Closure;
use Database\Seeders\Demo\Catalog\Listings;
use Database\Seeders\Demo\DemoRandom;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Fills a staging database with marketplace-sized data for the load test
 * (OPS-18.17): users, business profiles, listings and their media rows,
 * written in chunks of bulk INSERTs.
 *
 * Every row is computed from the run, the seed and its index alone, and a
 * listing is written in the same transaction as its photos. Rows whose id is
 * already there are left out, so a stopped run resumes (or a run grows) by
 * running the command again with the same run and seed. Search is not
 * touched; `scout:import` follows.
 */
final class LoadFixtureGenerator
{
    /** Placeholders per INSERT stay under SQLite's 32 766 and MySQL's 65 535. */
    private const int MAX_BINDINGS = 30_000;

    private const int RECOUNT_BATCH = 1_000;

    /**
     * @param (Closure(string $stage, int $done, int $total): void)|null $progress
     *
     * @throws LoadFixtureException in production, without reference data, or when the run was started with another seed
     */
    public function run(LoadFixtureOptions $options, ?Closure $progress = null): LoadFixtureReport
    {
        if (app()->isProduction()) {
            throw new LoadFixtureException('Load-test fixtures are never generated in production.');
        }

        $ids = new LoadFixtureIds($options->seed, $options->run);
        $this->ensureSameSeed($ids, $options);

        $rows = new LoadFixtureRows(
            $options,
            $ids,
            LoadFixtureCatalog::load(),
            // Nobody signs in as a fixture user: one hash of a password nobody knows.
            Hash::make(Str::password(32)),
            CarbonImmutable::now(),
        );
        $report = new LoadFixtureReport;
        $progress ??= static function (string $stage, int $done, int $total): void {};

        for ($chunk = 0; $chunk < $options->userChunks(); $chunk++) {
            $this->writeUsers($options, $ids, $rows, $chunk, $report);
            $progress('users', $chunk + 1, $options->userChunks());
        }

        for ($chunk = 0; $chunk < $options->adChunks(); $chunk++) {
            $this->writeListings($options, $ids, $rows, $chunk, $report);
            $progress('listings', $chunk + 1, $options->adChunks());
        }

        $this->recountActiveAds($options, $ids);

        return $report;
    }

    /**
     * Emails and phones depend on the run only, ids on the seed too: the same
     * run with another seed would collide on the unique columns halfway.
     */
    private function ensureSameSeed(LoadFixtureIds $ids, LoadFixtureOptions $options): void
    {
        $existing = DB::table('users')->where('email', $ids->email(0))->value('id');

        if ($existing !== null && $existing !== $ids->user(0)) {
            throw new LoadFixtureException("Run {$options->run} already exists with another --seed. Use the same seed to resume, or another --run.");
        }
    }

    private function writeUsers(LoadFixtureOptions $options, LoadFixtureIds $ids, LoadFixtureRows $rows, int $chunk, LoadFixtureReport $report): void
    {
        [$first, $end] = $options->bounds($chunk, $options->users);
        $random = new DemoRandom($ids->chunkSeed('users', $chunk));
        $users = [];
        $profiles = [];

        for ($index = $first; $index < $end; $index++) {
            $id = $ids->user($index);
            $users[$id] = $rows->user($index, $random);

            if ($rows->isBusiness($index)) {
                $profiles[$id] = $rows->businessProfile($index, $random);
            }
        }

        $found = $this->existing('users', array_keys($users));
        $users = array_values(array_diff_key($users, $found));
        $profiles = array_values(array_diff_key($profiles, $found));

        DB::transaction(function () use ($users, $profiles): void {
            $this->insert('users', $users);
            $this->insert('business_profiles', $profiles);
        });

        $report->usersWritten += count($users);
        $report->usersFound += count($found);
    }

    private function writeListings(LoadFixtureOptions $options, LoadFixtureIds $ids, LoadFixtureRows $rows, int $chunk, LoadFixtureReport $report): void
    {
        [$first, $end] = $options->bounds($chunk, $options->ads);
        $random = new DemoRandom($ids->chunkSeed('listings', $chunk));
        $listings = new Listings($random);
        $generated = [];

        for ($index = $first; $index < $end; $index++) {
            $generated[$ids->ad($index)] = $rows->listing($index, $random, $listings);
        }

        $found = $this->existing('ads', array_keys($generated));
        $ads = [];
        $media = [];

        foreach (array_diff_key($generated, $found) as $listing) {
            $ads[] = $listing['ad'];
            array_push($media, ...$listing['media']);
        }

        DB::transaction(function () use ($ads, $media): void {
            $this->insert('ads', $ads);
            $this->insert('media', $media);
        });

        $report->adsWritten += count($ads);
        $report->adsFound += count($found);
        $report->mediaWritten += count($media);
    }

    /**
     * @param list<string> $ids
     * @return array<array-key, int> the ids already in the table, as keys
     */
    private function existing(string $table, array $ids): array
    {
        return DB::table($table)->whereIn('id', $ids)->pluck('id')->flip()->all();
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function insert(string $table, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $perStatement = max(1, intdiv(self::MAX_BINDINGS, count($rows[0])));

        foreach (array_chunk($rows, $perStatement) as $batch) {
            DB::table($table)->insert($batch);
        }
    }

    /**
     * The bulk insert bypasses the observer that keeps users.active_ads_count,
     * so the fixture sellers are counted once at the end, a batch at a time.
     */
    private function recountActiveAds(LoadFixtureOptions $options, LoadFixtureIds $ids): void
    {
        $activeAds = DB::raw('(' . DB::table('ads')
            ->selectRaw('count(*)')
            ->whereColumn('ads.user_id', 'users.id')
            ->where('ads.status', AdStatus::ACTIVE->value)
            ->whereNull('ads.deleted_at')
            ->toRawSql() . ')');

        for ($first = 0; $first < $options->users; $first += self::RECOUNT_BATCH) {
            $batch = array_map($ids->user(...), range($first, min($options->users, $first + self::RECOUNT_BATCH) - 1));

            DB::table('users')->whereIn('id', $batch)->update(['active_ads_count' => $activeAds]);
        }
    }
}
