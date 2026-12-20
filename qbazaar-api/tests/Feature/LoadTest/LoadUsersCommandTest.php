<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Models\Ad;
use Database\Seeders\CategorySeeder;
use Database\Seeders\LoadTest\LoadUserTokens;
use Database\Seeders\LocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;

use function Pest\Laravel\artisan;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');

    seed([CategorySeeder::class, LocationSeeder::class]);
    runCommand('qbazaar:load-fixtures', ['--ads' => 200, '--users' => 8, '--media-per-ad' => 3, '--chunk' => 50])->assertSuccessful();
});

afterEach(function (): void {
    @unlink(usersFile());
});

/**
 * @param array<string, int|string> $options
 */
function runCommand(string $command, array $options): PendingCommand
{
    $pending = artisan($command, $options);
    assert($pending instanceof PendingCommand);

    return $pending;
}

function usersFile(): string
{
    return sys_get_temp_dir() . '/k6-users-test-' . getmypid() . '.json';
}

it('gives each member a token, a conversation to write in and an empty draft listing', function (): void {
    runCommand('qbazaar:load-users', ['--count' => 4, '--file' => usersFile()])->assertSuccessful();

    $rows = json_decode((string) file_get_contents(usersFile()), true, 512, JSON_THROW_ON_ERROR);

    expect($rows)->toHaveCount(4)
        ->and(array_keys($rows[0]))->toBe(['token', 'user_id', 'conversation_id', 'ad_id'])
        ->and(DB::table('personal_access_tokens')->where('name', LoadUserTokens::TOKEN_NAME)->count())->toBe(4)
        ->and(DB::table('conversations')->count())->toBe(4)
        ->and(DB::table('conversation_participants')->count())->toBe(8);

    $drafts = array_column($rows, 'ad_id');

    expect(DB::table('ads')->whereIn('id', $drafts)->where('status', AdStatus::DRAFT->value)->count())->toBe(4)
        ->and(DB::table('ads')->whereIn('id', $drafts)->whereNotIn('user_id', array_column($rows, 'user_id'))->exists())->toBeFalse()
        ->and(DB::table('media')->where('model_type', (new Ad)->getMorphClass())->whereIn('model_id', $drafts)->exists())->toBeFalse();
});

it('makes each member a participant of the conversation it names', function (): void {
    runCommand('qbazaar:load-users', ['--count' => 4, '--file' => usersFile()])->assertSuccessful();

    foreach (json_decode((string) file_get_contents(usersFile()), true, 512, JSON_THROW_ON_ERROR) as $row) {
        expect(DB::table('conversation_participants')
            ->where('conversation_id', $row['conversation_id'])
            ->where('user_id', $row['user_id'])
            ->exists())->toBeTrue();
    }
});

it('rejects a count it cannot serve', function (): void {
    runCommand('qbazaar:load-users', ['--count' => 1, '--file' => usersFile()])->assertExitCode(2);
});

it('refuses to run in production, before looking at the options', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    runCommand('qbazaar:load-users', ['--count' => 1, '--file' => usersFile()])->assertExitCode(1);

    expect(file_exists(usersFile()))->toBeFalse();
});
