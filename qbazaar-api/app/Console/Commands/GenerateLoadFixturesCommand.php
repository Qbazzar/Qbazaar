<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\LoadTest\LoadFixtureException;
use Database\Seeders\LoadTest\LoadFixtureGenerator;
use Database\Seeders\LoadTest\LoadFixtureOptions;
use Illuminate\Console\Command;
use Symfony\Component\Console\Helper\ProgressBar;

/**
 * Scale data for the staging load test (OPS-18.17, DOCS/LOAD-TEST.md).
 * There is deliberately no flag that lets it run in production.
 */
class GenerateLoadFixturesCommand extends Command
{
    protected $signature = 'qbazaar:load-fixtures
        {--ads=100000 : Listings to generate}
        {--users= : Members to generate (default: one for every 5 listings)}
        {--media-per-ad=10 : Average photos per listing (media rows only; no files are written)}
        {--business-share=0.1 : Share of the members that are business accounts}
        {--seed=974 : Seed of the generator; the same run and seed always give the same rows}
        {--run=1 : Run number 1-9; keeps the fixtures of different runs apart}
        {--chunk=1000 : Users or listings per transaction}';

    protected $description = 'Generate marketplace-sized fixtures (100k listings, about 1M media rows) on a staging database for the load test. Never in production.';

    private ?ProgressBar $bar = null;

    private ?string $stage = null;

    public function handle(LoadFixtureGenerator $generator): int
    {
        if ($this->laravel->isProduction()) {
            $this->components->error('Refusing to generate load-test fixtures in production. Run this on staging only.');

            return self::FAILURE;
        }

        $options = $this->fixtureOptions();

        if ($options === null) {
            return self::INVALID;
        }

        $this->components->info(sprintf(
            'Run %d, seed %d: %s members, %s listings, about %s media rows.',
            $options->run,
            $options->seed,
            number_format($options->users),
            number_format($options->ads),
            number_format($options->ads * $options->mediaPerAd),
        ));

        try {
            $report = $generator->run($options, $this->advance(...));
        } catch (LoadFixtureException $failure) {
            $this->components->error($failure->getMessage());

            return self::FAILURE;
        } finally {
            $this->finishBar();
        }

        $this->table(['', 'Written', 'Already there'], $report->rows());
        $this->components->info('Next: php artisan scout:sync-index-settings, php artisan scout:import "App\Models\Ad", then ANALYZE TABLE users, ads, media (DOCS/LOAD-TEST.md).');

        return self::SUCCESS;
    }

    private function fixtureOptions(): ?LoadFixtureOptions
    {
        $ads = $this->integerOption('ads', 1, LoadFixtureOptions::MAX_ADS);
        $users = $this->option('users') === null
            ? ($ads === null ? null : max(1, intdiv($ads, 5)))
            : $this->integerOption('users', 1, LoadFixtureOptions::MAX_USERS);
        $mediaPerAd = $this->integerOption('media-per-ad', 1, LoadFixtureOptions::MAX_MEDIA_PER_AD);
        $seed = $this->integerOption('seed', 0, PHP_INT_MAX);
        $run = $this->integerOption('run', LoadFixtureOptions::MIN_RUN, LoadFixtureOptions::MAX_RUN);
        $chunk = $this->integerOption('chunk', 1, 10_000);
        $businessShare = filter_var($this->option('business-share'), FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => 0, 'max_range' => 1]]);

        if ($businessShare === false) {
            $this->components->error('--business-share must be a number between 0 and 1.');

            return null;
        }

        if ($ads === null || $users === null || $mediaPerAd === null || $seed === null || $run === null || $chunk === null) {
            return null;
        }

        return new LoadFixtureOptions($ads, $users, $mediaPerAd, $businessShare, $seed, $run, $chunk);
    }

    private function integerOption(string $name, int $min, int $max): ?int
    {
        $value = filter_var($this->option($name), FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

        if ($value === false) {
            $this->components->error("--{$name} must be a whole number between {$min} and {$max}.");

            return null;
        }

        return $value;
    }

    private function advance(string $stage, int $done, int $total): void
    {
        if ($this->stage !== $stage) {
            $this->finishBar();
            $this->stage = $stage;
            $this->bar = $this->output->createProgressBar($total);
            $this->bar->setFormat("  {$stage}: %current%/%max% chunks [%bar%] %elapsed:6s%");
        }

        $this->bar?->setProgress($done);
    }

    private function finishBar(): void
    {
        if ($this->bar === null) {
            return;
        }

        $this->bar->finish();
        $this->newLine();
        $this->bar = null;
    }
}
