<?php

declare(strict_types=1);

use App\Models\Ad;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Services\Demo\OrphanMediaSweeper;
use App\Services\Ledger\LedgerReconciler;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsDemoWorld;
use Tests\Concerns\CreatesAds;
use Tests\Concerns\ManagesMoney;
use Tests\Concerns\ProvisionsDemoAccounts;

uses(RefreshDatabase::class, CreatesAds::class, ManagesMoney::class, ProvisionsDemoAccounts::class, BuildsDemoWorld::class);

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->seedReferenceData();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->runDemoAccountsCommand();
});

it('deletes every demo row and keeps the admin and the real member with their own data', function (): void {
    $world = $this->seedDemoWorld();
    $admin = User::query()->where('email', 'admin@qbazaar.qa')->firstOrFail();

    $exit = Artisan::call('qbazaar:purge-demo-data', ['--force' => true]);

    expect($exit)->toBe(0)
        ->and(User::withTrashed()->where('is_demo', true)->count())->toBe(0)
        ->and(User::withTrashed()->where('email', 'like', '%@demo.qbazaar.qa')->count())->toBe(0)
        ->and(User::withTrashed()->where('email', 'like', '%@load-test.invalid')->count())->toBe(0)
        ->and(User::query()->whereKey($admin->id)->exists())->toBeTrue()
        ->and(User::query()->whereKey($world['member']->id)->exists())->toBeTrue()
        ->and(Ad::query()->pluck('id')->all())->toBe([$world['memberAd']->id])
        ->and(DB::table('media')->where('model_type', Ad::class)->pluck('model_id')->all())->toBe([$world['memberAd']->id]);

    foreach (['offers', 'purchase_requests', 'orders', 'conversations', 'messages', 'reports', 'withdrawals', 'commission_settlements', 'support_tickets', 'business_profiles', 'favorites'] as $table) {
        expect(DB::table($table)->count())->toBe($table === 'favorites' ? 1 : 0, $table);
    }

    expect(LedgerAccount::query()->where('owner_type', 'user')->pluck('owner_id')->all())->toBe([$world['member']->id])
        ->and(DB::table('ledger_entries')->count())->toBeGreaterThan(0)
        ->and(app(LedgerReconciler::class)->run()->isClean())->toBeTrue();
});

it('is idempotent: a second run finds nothing', function (): void {
    $this->seedDemoWorld();
    Artisan::call('qbazaar:purge-demo-data', ['--force' => true]);

    expect(Artisan::call('qbazaar:purge-demo-data', ['--force' => true]))->toBe(0)
        ->and(User::withTrashed()->where('email', 'like', '%@demo.qbazaar.qa')->count())->toBe(0);
});

it('changes nothing on a dry run and lists what would go', function (): void {
    $this->seedDemoWorld();
    $before = [User::withTrashed()->count(), Ad::withTrashed()->count(), DB::table('ledger_entries')->count(), DB::table('media')->count()];

    $exit = Artisan::call('qbazaar:purge-demo-data', ['--dry-run' => true]);
    $output = Artisan::output();

    expect($exit)->toBe(0)
        ->and($output)->toContain('demo staff')->toContain('ledger_transactions')
        ->and([User::withTrashed()->count(), Ad::withTrashed()->count(), DB::table('ledger_entries')->count(), DB::table('media')->count()])->toBe($before);
});

it('refuses to run in production without --force and the database name', function (): void {
    $this->seedDemoWorld();
    app()->detectEnvironment(fn (): string => 'production');
    $users = User::withTrashed()->count();

    expect(Artisan::call('qbazaar:purge-demo-data'))->toBe(1)
        ->and(Artisan::call('qbazaar:purge-demo-data', ['--force' => true]))->toBe(1)
        ->and(Artisan::call('qbazaar:purge-demo-data', ['--force' => true, '--confirm-database' => 'wrong']))->toBe(1)
        ->and(User::withTrashed()->count())->toBe($users);

    $database = (string) config('database.connections.' . config('database.default') . '.database');

    expect(Artisan::call('qbazaar:purge-demo-data', ['--force' => true, '--confirm-database' => $database]))->toBe(0)
        ->and(User::withTrashed()->where('email', 'like', '%@demo.qbazaar.qa')->count())->toBe(0);
});

it('aborts when no real super admin would be left', function (): void {
    $this->seedDemoWorld();
    $admin = User::query()->where('email', 'admin@qbazaar.qa')->firstOrFail();
    $admin->forceFill(['is_demo' => true])->save();
    $users = User::withTrashed()->count();

    expect(Artisan::call('qbazaar:purge-demo-data', ['--force' => true]))->toBe(1)
        ->and(User::withTrashed()->count())->toBe($users);
});

it('sweeps only media folders without a row, under the media prefix, and counts them in a dry run', function (): void {
    Storage::fake('r2');
    config(['media-library.disk_name' => 'r2']);
    $insertMedia = fn (): int => DB::table('media')->insertGetId([
        'model_type' => User::class, 'model_id' => (string) Str::ulid(), 'uuid' => (string) Str::uuid(),
        'collection_name' => 'x', 'name' => 'x', 'file_name' => 'x.jpg', 'disk' => 'r2', 'size' => 1, 'manipulations' => '[]',
        'custom_properties' => '[]', 'generated_conversions' => '[]', 'responsive_images' => '[]', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $orphan = $insertMedia();
    $live = $insertMedia();
    DB::table('media')->where('id', $orphan)->delete();
    $inFlight = $live + 5;
    $disk = Storage::disk('r2');
    $disk->put("{$live}/photo.jpg", 'live');
    $disk->put("{$orphan}/photo.jpg", 'orphan-bytes');
    $disk->put("{$orphan}/conversions/thumb.jpg", 'xx');
    $disk->put("{$inFlight}/photo.jpg", 'newer than any row');
    $disk->put('backups/db.sql', 'not media');
    $disk->put('robots.txt', 'loose file');

    $sweeper = app(OrphanMediaSweeper::class);
    expect($sweeper->measure('r2'))->toBe(['directories' => 1, 'files' => 2, 'bytes' => 14])
        ->and($disk->exists("{$orphan}/photo.jpg"))->toBeTrue();

    expect(Artisan::call('qbazaar:purge-demo-data', ['--only-orphan-files' => true, '--force' => true]))->toBe(0)
        ->and($disk->exists("{$orphan}/photo.jpg"))->toBeFalse()
        ->and($disk->exists("{$orphan}/conversions/thumb.jpg"))->toBeFalse()
        ->and($disk->exists("{$live}/photo.jpg"))->toBeTrue()
        ->and($disk->exists("{$inFlight}/photo.jpg"))->toBeTrue()
        ->and($disk->exists('backups/db.sql'))->toBeTrue()
        ->and($disk->exists('robots.txt'))->toBeTrue();
});

it('removes the files of purged ads when asked to', function (): void {
    $world = $this->seedDemoWorld();
    $demoMedia = $world['demoAd']->getFirstMedia('images');
    $kept = $world['memberAd']->getFirstMedia('images');

    Artisan::call('qbazaar:purge-demo-data', ['--force' => true, '--with-orphan-files' => true]);

    expect(Storage::disk($demoMedia->disk)->exists($demoMedia->getPathRelativeToRoot()))->toBeFalse()
        ->and(Storage::disk($kept->disk)->exists($kept->getPathRelativeToRoot()))->toBeTrue();
});
