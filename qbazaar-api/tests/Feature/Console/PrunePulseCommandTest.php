<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\artisan;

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

    artisan('pulse:prune-old')->assertSuccessful();

    expect(DB::table('pulse_entries')->count())->toBe(1);
});
