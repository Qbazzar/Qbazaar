<?php

declare(strict_types=1);

use App\Models\Page;
use Database\Seeders\Content\PrivacyPolicy;
use Database\Seeders\PageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\getJson;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

function runPrivacyPolicyMigration(string $direction = 'up'): void
{
    $migration = require database_path('migrations/2026_12_02_2_000001_write_privacy_policy_page.php');

    $migration->{$direction}();
}

/** The privacy page as the first PageSeeder left it on the live site. */
function seedPlaceholderPrivacyPage(): void
{
    DB::table('pages')->where('slug', 'privacy')->delete();
    DB::table('pages')->insert([
        'id' => (string) Str::ulid(),
        'slug' => 'privacy',
        'title' => json_encode(['ar' => 'سياسة الخصوصية', 'en' => 'Privacy Policy'], JSON_UNESCAPED_UNICODE),
        'body' => json_encode(PrivacyPolicy::PLACEHOLDER_BODY, JSON_UNESCAPED_UNICODE),
        'is_published' => true,
        'published_at' => now()->subMonths(2),
        'display_order' => 3,
        'created_at' => now()->subMonths(2),
        'updated_at' => now()->subMonths(2),
    ]);
}

function privacyPage(): Page
{
    return Page::query()->where('slug', 'privacy')->firstOrFail();
}

it('replaces the placeholder with the full policy in both languages', function (): void {
    seedPlaceholderPrivacyPage();
    $id = privacyPage()->id;

    runPrivacyPolicyMigration();

    $page = privacyPage();
    expect($page->id)->toBe($id)
        ->and($page->body)->toBe(PrivacyPolicy::BODY)
        ->and($page->meta_description)->toBe(PrivacyPolicy::META_DESCRIPTION)
        ->and($page->is_published)->toBeTrue()
        ->and($page->published_at?->isToday())->toBeTrue();
});

it('covers what the apps collect and how to delete the account', function (): void {
    foreach (['email', 'mobile number', 'photo', 'messages', 'push notification token', 'cash', 'Delete Account', 'qbazaar.qa/account/data', 'precise location'] as $topic) {
        expect(PrivacyPolicy::BODY['en'])->toContain($topic);
    }

    foreach (['البريد', 'جوال', 'الرسائل', 'الإشعارات', 'نقداً', 'حذف الحساب', 'qbazaar.qa/account/data', 'موقعك الدقيق'] as $topic) {
        expect(PrivacyPolicy::BODY['ar'])->toContain($topic);
    }
});

it('never overwrites a policy the owner edited', function (): void {
    seedPlaceholderPrivacyPage();
    privacyPage()->update(['body' => ['ar' => '<p>نص المالك</p>', 'en' => '<p>The owner wrote this.</p>']]);

    runPrivacyPolicyMigration();

    expect(privacyPage()->body['en'])->toBe('<p>The owner wrote this.</p>');
});

it('creates the page when it is missing', function (): void {
    DB::table('pages')->where('slug', 'privacy')->delete();

    runPrivacyPolicyMigration();

    expect(privacyPage()->body)->toBe(PrivacyPolicy::BODY)
        ->and(privacyPage()->title['en'])->toBe('Privacy Policy');
});

it('serves the new text at once from the public endpoint', function (): void {
    seedPlaceholderPrivacyPage();
    Cache::flush();
    getJson('/api/v1/pages/privacy')->assertOk()->assertJsonPath('data.body.en', PrivacyPolicy::PLACEHOLDER_BODY['en']);

    runPrivacyPolicyMigration();

    getJson('/api/v1/pages/privacy')->assertOk()->assertJsonPath('data.body.en', PrivacyPolicy::BODY['en']);
});

it('puts the placeholder back on rollback only while the text is untouched', function (): void {
    seedPlaceholderPrivacyPage();
    runPrivacyPolicyMigration();

    runPrivacyPolicyMigration('down');

    expect(privacyPage()->body)->toBe(PrivacyPolicy::PLACEHOLDER_BODY);

    runPrivacyPolicyMigration();
    privacyPage()->update(['body' => ['ar' => '<p>نص المالك</p>', 'en' => '<p>Edited after the release.</p>']]);

    runPrivacyPolicyMigration('down');

    expect(privacyPage()->body['en'])->toBe('<p>Edited after the release.</p>');
});

it('seeds the same policy on a fresh install', function (): void {
    seed(PageSeeder::class);

    expect(privacyPage()->body['en'])->toContain('Data and Purposes of Processing')
        ->and(privacyPage()->body['ar'])->toContain('البيانات وأغراض المعالجة');
});
