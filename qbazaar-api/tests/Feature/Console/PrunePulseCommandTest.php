<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function pulseEntry(int $timestamp): void
{
    DB::table('pulse_entries')->insert([
        'timestamp' => $timestamp,
        'type' => 'cache_hit',
        'key' => 'k',
        'key_hash' => md5('k'),
        'value' => null,
    ]);
}

it('deletes pulse rows older than the retention window and keeps recent ones', function (): void {
    config(['qbazaar.retention.pulse_days' => 7]);
    pulseEntry(now()->subDays(30)->getTimestamp());
    pulseEntry(now()->subDays(2)->getTimestamp());

    Artisan::call('pulse:prune-old');

    expect(DB::table('pulse_entries')->count())->toBe(1);
});

it('trims old aggregates and works through more rows than one batch', function (): void {
    config(['qbazaar.retention.pulse_days' => 7, 'qbazaar.retention.prune_chunk' => 2]);
    foreach (range(1, 5) as $i) {
        pulseEntry(now()->subDays(30)->getTimestamp() + $i);
    }
    pulseEntry(now()->getTimestamp());

    foreach ([now()->subDays(30)->getTimestamp(), now()->subDays(20)->getTimestamp(), now()->getTimestamp()] as $i => $bucket) {
        DB::table('pulse_aggregates')->insert([
            'bucket' => $bucket, 'period' => 60, 'type' => 'cache_hit', 'key' => "k{$i}",
            'key_hash' => md5("k{$i}"), 'aggregate' => 'count', 'value' => 1, 'count' => 1,
        ]);
    }

    Artisan::call('pulse:prune-old');

    expect(DB::table('pulse_entries')->count())->toBe(1)
        ->and(DB::table('pulse_aggregates')->count())->toBe(1);
});
