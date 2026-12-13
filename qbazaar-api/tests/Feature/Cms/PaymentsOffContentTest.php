<?php

declare(strict_types=1);

use App\Services\Content\PaymentsOffContentRewriter;
use Database\Seeders\Content\PrivacyPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

function storePrivacyBody(array $body): void
{
    DB::table('pages')->where('slug', 'privacy')->delete();
    DB::table('pages')->insert([
        'id' => (string) Str::ulid(),
        'slug' => 'privacy',
        'title' => json_encode(['ar' => 'سياسة الخصوصية', 'en' => 'Privacy Policy'], JSON_UNESCAPED_UNICODE),
        'body' => json_encode($body, JSON_UNESCAPED_UNICODE),
        'is_published' => true,
        'published_at' => now()->subMonth(),
        'display_order' => 3,
        'created_at' => now()->subMonth(),
        'updated_at' => now()->subMonth(),
    ]);
}

function storedPrivacyBody(): array
{
    return json_decode((string) DB::table('pages')->where('slug', 'privacy')->value('body'), true);
}

function storeHelpCategory(array $name): void
{
    DB::table('help_categories')->where('slug', 'payments-safety')->delete();
    DB::table('help_categories')->insert([
        'id' => (string) Str::ulid(),
        'slug' => 'payments-safety',
        'name' => json_encode($name, JSON_UNESCAPED_UNICODE),
        'display_order' => 4,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function storedHelpCategoryName(): array
{
    return json_decode((string) DB::table('help_categories')->where('slug', 'payments-safety')->value('name'), true);
}

it('no longer promises commissions, wallet withdrawals or bank transfers in the privacy policy', function (): void {
    foreach (['en' => ['commission', 'withdrawal', 'IBAN', 'bank transfer', 'wallet'], 'ar' => ['عمولات', 'سحوب', 'IBAN', 'محفظته']] as $locale => $words) {
        foreach ($words as $word) {
            expect(PrivacyPolicy::BODY[$locale])->not->toContain($word);
        }
    }
});

it('replaces the seeded privacy policy that talked about payments, once', function (): void {
    storePrivacyBody(PrivacyPolicy::BODY_WITH_PAYMENTS);
    $rewriter = app(PaymentsOffContentRewriter::class);

    expect($rewriter->run()['pages'])->toBe(1)
        ->and(storedPrivacyBody())->toBe(PrivacyPolicy::BODY)
        ->and($rewriter->run()['pages'])->toBe(0)
        ->and(storedPrivacyBody())->toBe(PrivacyPolicy::BODY);
});

it('keeps a privacy policy language the staff edited and replaces the other one', function (): void {
    $edited = '<p>Our own wording.</p>';
    storePrivacyBody(['ar' => PrivacyPolicy::BODY_WITH_PAYMENTS['ar'], 'en' => $edited]);

    app(PaymentsOffContentRewriter::class)->run();

    expect(storedPrivacyBody())->toBe(['ar' => PrivacyPolicy::BODY['ar'], 'en' => $edited]);
});

it('serves the new privacy text at once from the public endpoint', function (): void {
    storePrivacyBody(PrivacyPolicy::BODY_WITH_PAYMENTS);
    getJson('/api/v1/pages/privacy')->assertOk()->assertJsonPath('data.body.en', PrivacyPolicy::BODY_WITH_PAYMENTS['en']);

    app(PaymentsOffContentRewriter::class)->run();

    getJson('/api/v1/pages/privacy')->assertOk()->assertJsonPath('data.body.en', PrivacyPolicy::BODY['en']);
});

it('renames the help category that was called Payments and Safety, unless staff renamed it', function (): void {
    storeHelpCategory(['ar' => 'الدفع والأمان', 'en' => 'Payments & Safety']);
    app(PaymentsOffContentRewriter::class)->run();

    expect(storedHelpCategoryName())->toBe(['ar' => 'السلامة', 'en' => 'Safety']);

    storeHelpCategory(['ar' => 'الدفع والأمان', 'en' => 'Trust centre']);
    app(PaymentsOffContentRewriter::class)->run();

    expect(storedHelpCategoryName())->toBe(['ar' => 'السلامة', 'en' => 'Trust centre']);
});

it('runs from the migration and leaves a missing page alone', function (): void {
    DB::table('pages')->where('slug', 'privacy')->delete();
    DB::table('help_categories')->where('slug', 'payments-safety')->delete();

    $migration = require database_path('migrations/2026_12_12_2_000001_rewrite_content_for_payments_off.php');
    $migration->up();

    expect(DB::table('pages')->where('slug', 'privacy')->exists())->toBeFalse();
});

it('rolls back to the old wording only where the text is still the one it wrote', function (): void {
    storeHelpCategory(['ar' => 'السلامة', 'en' => 'Trust centre']);

    $migration = require database_path('migrations/2026_12_12_2_000001_rewrite_content_for_payments_off.php');
    $migration->down();

    expect(storedHelpCategoryName())->toBe(['ar' => 'الدفع والأمان', 'en' => 'Trust centre']);
});
