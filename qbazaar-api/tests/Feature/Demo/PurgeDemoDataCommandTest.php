<?php

declare(strict_types=1);

use App\Enums\DemoAccount;
use App\Enums\SettlementStatus;
use App\Models\Ad;
use App\Models\AdPromotion;
use App\Models\Conversation;
use App\Models\LedgerAccount;
use App\Models\Order;
use App\Models\User;
use App\Services\Account\AccountEraser;
use App\Services\Demo\DemoAccountList;
use App\Services\Demo\DemoDataPurger;
use App\Services\Demo\DemoDataScope;
use App\Services\Demo\OrphanMediaSweeper;
use App\Services\Ledger\LedgerReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
    $this->provisionDemoAccounts();
});

/** @param array<string, mixed> $extra */
function purgeArgs(array $extra = []): array
{
    return [
        '--force' => true,
        '--confirm-database' => (string) config('database.connections.' . config('database.default') . '.database'),
        ...$extra,
    ];
}

it('deletes every demo row and keeps the admin and the real member with their own data', function (): void {
    $world = $this->seedDemoWorld();
    $admin = User::query()->where('email', 'admin@qbazaar.qa')->firstOrFail();

    $exit = Artisan::call('qbazaar:purge-demo-data', purgeArgs());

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
    Artisan::call('qbazaar:purge-demo-data', purgeArgs());

    expect(Artisan::call('qbazaar:purge-demo-data', purgeArgs()))->toBe(0)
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

it('refuses a real run without --force and the matching database name, in any environment', function (): void {
    $this->seedDemoWorld();
    $users = User::withTrashed()->count();

    expect(Artisan::call('qbazaar:purge-demo-data'))->toBe(1)
        ->and(Artisan::call('qbazaar:purge-demo-data', ['--force' => true]))->toBe(1)
        ->and(Artisan::call('qbazaar:purge-demo-data', ['--force' => true, '--confirm-database' => 'wrong']))->toBe(1)
        ->and(User::withTrashed()->count())->toBe($users)
        ->and(Artisan::call('qbazaar:purge-demo-data', purgeArgs()))->toBe(0)
        ->and(User::withTrashed()->where('email', 'like', '%@demo.qbazaar.qa')->count())->toBe(0);
});

it('aborts when no real super admin would be left', function (): void {
    $this->seedDemoWorld();
    $admin = User::query()->where('email', 'admin@qbazaar.qa')->firstOrFail();
    $admin->forceFill(['is_demo' => true])->save();
    $users = User::withTrashed()->count();

    expect(Artisan::call('qbazaar:purge-demo-data', purgeArgs()))->toBe(1)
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

    config(['filesystems.disks.r2.driver' => 's3', 'filesystems.disks.r2.bucket' => 'test-bucket']);
    $sweeper = app(OrphanMediaSweeper::class);
    expect($sweeper->report('r2'))->toBe(['directories' => 1, 'files' => 2, 'bytes' => 14])
        ->and($disk->exists("{$orphan}/photo.jpg"))->toBeTrue();

    expect(Artisan::call('qbazaar:purge-demo-data', purgeArgs(['--only-orphan-files' => true, '--dry-run' => true])))->toBe(0)
        ->and(Artisan::output())->toContain('test-bucket')->toContain('s3')
        ->and($disk->exists("{$orphan}/photo.jpg"))->toBeTrue()
        ->and(Artisan::call('qbazaar:purge-demo-data', purgeArgs(['--only-orphan-files' => true])))->toBe(1)
        ->and($disk->exists("{$orphan}/photo.jpg"))->toBeTrue()
        ->and(Artisan::call('qbazaar:purge-demo-data', purgeArgs(['--only-orphan-files' => true, '--confirm-bucket' => 'other-bucket'])))->toBe(1)
        ->and($disk->exists("{$orphan}/photo.jpg"))->toBeTrue()
        ->and(Artisan::call('qbazaar:purge-demo-data', purgeArgs(['--only-orphan-files' => true, '--confirm-bucket' => 'x, test-bucket'])))->toBe(0)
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

    Artisan::call('qbazaar:purge-demo-data', purgeArgs(['--with-orphan-files' => true]));

    expect(Storage::disk($demoMedia->disk)->exists($demoMedia->getPathRelativeToRoot()))->toBeFalse()
        ->and(Storage::disk($kept->disk)->exists($kept->getPathRelativeToRoot()))->toBeTrue();
});

it('purges a sign-in demo account together with its ad, order, ledger, settlement and promotion', function (): void {
    $seller = $this->demoUser(DemoAccount::SELLER_BUSINESS);
    $buyer = $this->demoUser(DemoAccount::BUYER_1);
    $ad = $this->makeAd($seller, ['status' => 'active']);
    $ad->addMedia(UploadedFile::fake()->image('photo.jpg', 40, 40))->toMediaCollection('images');
    $media = $ad->getFirstMedia('images');
    Order::factory()->create(['ad_id' => $ad->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
    $this->owesCommission($seller, '5.00');
    $this->settlementOf($seller, SettlementStatus::PENDING);
    AdPromotion::factory()->create(['ad_id' => $ad->id, 'user_id' => $seller->id]);
    $this->owesCommission(User::factory()->create(['email' => 'real@example.com']), '2.00');

    expect(Artisan::call('qbazaar:purge-demo-data', purgeArgs()))->toBe(0)
        ->and(User::withTrashed()->where('is_demo', true)->count())->toBe(0)
        ->and(Ad::withTrashed()->count())->toBe(0)
        ->and(DB::table('media')->count())->toBe(0)
        ->and(Storage::disk($media->disk)->exists($media->getPathRelativeToRoot()))->toBeFalse();

    foreach (['orders', 'commission_settlements', 'ad_promotions'] as $table) {
        expect(DB::table($table)->count())->toBe($table === 'orders' ? 1 : 0, $table);
    }

    expect(DB::table('ledger_accounts')->where('owner_type', 'user')->count())->toBe(1)
        ->and(app(LedgerReconciler::class)->run()->isClean())->toBeTrue();
});

it('leaves look-alike addresses and their data alone', function (): void {
    $this->seedDemoWorld();
    $kept = [];

    foreach (['x@demo.qbazaar.qa.evil.com', 'demo.qbazaar.qa@gmail.com', 'someone@notdemo.qbazaar.qa'] as $email) {
        $user = User::factory()->create(['email' => $email]);
        $kept[] = $this->makeAd($user, ['status' => 'active'])->id;
    }

    expect(Artisan::call('qbazaar:purge-demo-data', purgeArgs()))->toBe(0)
        ->and(User::query()->whereIn('email', ['x@demo.qbazaar.qa.evil.com', 'demo.qbazaar.qa@gmail.com', 'someone@notdemo.qbazaar.qa'])->count())->toBe(3)
        ->and(Ad::query()->whereIn('id', $kept)->count())->toBe(3);
});

it('shows how many selected rows involve real users, and counts only demo staff as staff', function (): void {
    $this->seedDemoWorld();

    $shared = app(DemoDataPurger::class)->sharedWithRealUsers();
    $kinds = app(DemoDataScope::class)->userKinds();

    expect($shared['orders'])->toBe(4)
        ->and($shared['conversations'])->toBe(2)
        ->and($shared['reports'])->toBe(2)
        ->and($kinds['demo staff'])->toBe(1);

    Artisan::call('qbazaar:purge-demo-data', ['--dry-run' => true]);

    expect(Artisan::output())->toContain('also involve a real');
});

it('keeps the sign-in list for the re-run and reports the failure when a user cannot be erased', function (): void {
    app(DemoAccountList::class)->replace([['role' => 'buyer_1', 'identifier' => DemoAccount::BUYER_1->email(), 'password' => 'x', 'sign_in' => 'site', 'admin_url' => null]]);
    $this->mock(AccountEraser::class, fn ($mock) => $mock->shouldReceive('erase')->andThrow(new RuntimeException('boom')));

    expect(Artisan::call('qbazaar:purge-demo-data', purgeArgs()))->toBe(1)
        ->and(Artisan::output())->toContain('boom')->toContain('left as they are')
        ->and(app(DemoAccountList::class)->entries())->not->toBeEmpty();
});

it('aborts with nothing deleted when a reversal outside the demo set undoes a demo transaction', function (): void {
    $seller = $this->demoUser(DemoAccount::SELLER_BUSINESS);
    $this->owesCommission($seller, '5.00');
    DB::table('ledger_transactions')->insert([
        'id' => (string) Str::ulid(), 'type' => 'adjustment', 'idempotency_key' => 'test:reversal',
        'created_by_type' => 'system', 'reversal_of' => DB::table('ledger_transactions')->value('id'),
        'posted_at' => now(), 'created_at' => now(),
    ]);
    $users = User::withTrashed()->count();

    expect(Artisan::call('qbazaar:purge-demo-data', purgeArgs()))->toBe(1)
        ->and(Artisan::output())->toContain('reverses a demo transaction')
        ->and(User::withTrashed()->count())->toBe($users);
});

it('keeps a real user that sits on a demo address when asked to, with its role and its own ad', function (): void {
    $world = $this->seedDemoWorld();
    $owner = User::factory()->create(['email' => 'owner@demo.qbazaar.qa']);
    $owner->assignRole('super_admin');
    $ownAd = $this->makeAd($owner, ['status' => 'active']);
    Conversation::factory()->create(['ad_id' => $world['demoAd']->id, 'buyer_id' => $owner->id, 'seller_id' => $world['demoSeller']->id]);

    Artisan::call('qbazaar:purge-demo-data', purgeArgs(['--dry-run' => true, '--keep' => ' Owner@Demo.qbazaar.qa ']));
    expect(Artisan::output())->toContain('Kept by --keep')->toContain('owner@demo.qbazaar.qa');

    expect(Artisan::call('qbazaar:purge-demo-data', purgeArgs(['--keep' => ' Owner@Demo.qbazaar.qa '])))->toBe(0)
        ->and(User::query()->whereKey($owner->id)->exists())->toBeTrue()
        ->and($owner->fresh()->hasRole('super_admin'))->toBeTrue()
        ->and(Ad::query()->whereKey($ownAd->id)->exists())->toBeTrue()
        ->and(Conversation::query()->count())->toBe(0)
        ->and(User::withTrashed()->where('email', 'like', '%@demo.qbazaar.qa')->pluck('email')->all())->toBe(['owner@demo.qbazaar.qa']);
});

it('aborts with nothing deleted when --keep names an unknown address or a sign-in demo account', function (): void {
    $this->seedDemoWorld();
    $users = User::withTrashed()->count();

    expect(Artisan::call('qbazaar:purge-demo-data', purgeArgs(['--keep' => 'nobody@example.com'])))->toBe(1)
        ->and(Artisan::output())->toContain('no user has the address')
        ->and(Artisan::call('qbazaar:purge-demo-data', purgeArgs(['--keep' => DemoAccount::BUYER_1->email()])))->toBe(1)
        ->and(Artisan::output())->toContain('cannot be kept')
        ->and(User::withTrashed()->count())->toBe($users);
});
