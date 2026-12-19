<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\HelpArticle;
use App\Models\Page;
use App\Services\Content\PaymentsOffContentRewriter;
use Database\Seeders\CategorySeeder;
use Database\Seeders\Content\CategoryCopy;
use Database\Seeders\Content\HelpCopy;
use Database\Seeders\Content\SitePages;
use Database\Seeders\HelpSeeder;
use Database\Seeders\PageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

use function Pest\Laravel\getJson;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

function runSiteCopyMigration(): void
{
    $migration = require database_path('migrations/2026_12_19_1_000001_write_site_copy_december_2026.php');

    $migration->up();
}

function putPlaceholderPage(string $slug): void
{
    Page::query()->where('slug', $slug)->update([
        'title' => ['ar' => 'قديم', 'en' => 'Old'],
        'body' => ['ar' => '<p>سيتم إضافة محتوى هذه الصفحة قريباً.</p>', 'en' => '<p>Content for this page is coming soon.</p>'],
    ]);
}

it('replaces the placeholder and seed pages with the new copy', function (): void {
    seed(PageSeeder::class);
    foreach (['careers', 'about', 'terms'] as $slug) {
        putPlaceholderPage($slug);
    }

    runSiteCopyMigration();

    $careers = Page::query()->where('slug', 'careers')->firstOrFail();

    expect($careers->title)->toBe(['ar' => 'العمل لدى كيو بازار', 'en' => 'Careers at Q Bazaar'])
        ->and($careers->body['en'])->toContain('Careers Enquiry')
        ->and(Page::query()->where('body->en', 'like', '%coming soon%')->count())->toBe(0);
});

it('creates the published posting rules page and does not duplicate it on a second run', function (): void {
    runSiteCopyMigration();
    runSiteCopyMigration();

    expect(Page::query()->where('slug', 'posting-rules')->count())->toBe(1);

    $rules = Page::query()->where('slug', 'posting-rules')->firstOrFail();

    expect($rules->is_published)->toBeTrue()
        ->and($rules->title['en'])->toBe('Posting Rules');
});

it('publishes the legal notice without any bracketed company data', function (): void {
    runSiteCopyMigration();

    $notice = Page::query()->where('slug', 'legal-notice')->firstOrFail();

    foreach (['ar', 'en'] as $locale) {
        expect($notice->body[$locale])->not->toContain('[')
            ->and($notice->body[$locale])->not->toContain(']');
    }

    expect($notice->body['en'])->toContain('Platform trading name: Q Bazaar.');
});

it('never promises online payment in the new copy', function (): void {
    foreach (SitePages::PAGES as $page) {
        expect(strtolower($page['body']['en']))->not->toContain('online payment')
            ->and(strtolower($page['body']['en']))->not->toContain('pay online');
    }

    expect(SitePages::PAGES['terms']['body']['en'])->toContain('payment is made directly to the seller');
});

it('leaves the payments-off rewriter nothing to replace', function (): void {
    runSiteCopyMigration();

    expect((new PaymentsOffContentRewriter)->run()['pages'])->toBe(0)
        ->and(getJson('/api/v1/pages/privacy')->assertOk()->json('data.body.en'))->toContain('Data and Purposes of Processing');
});

it('updates the help articles and adds the FAQ article first in its category', function (): void {
    seed(HelpSeeder::class);
    HelpArticle::query()->where('slug', 'creating-your-account')->update(['title' => ['ar' => 'x', 'en' => 'x'], 'excerpt' => null]);
    HelpArticle::query()->where('slug', HelpCopy::FAQ_SLUG)->delete();

    runSiteCopyMigration();
    runSiteCopyMigration();

    $article = HelpArticle::query()->where('slug', 'creating-your-account')->firstOrFail();
    expect(HelpArticle::query()->where('slug', HelpCopy::FAQ_SLUG)->count())->toBe(1);

    $faq = HelpArticle::query()->where('slug', HelpCopy::FAQ_SLUG)->with('category')->firstOrFail();

    expect($article->title['en'])->toBe('Create Your Account')
        ->and($article->excerpt['en'] ?? null)->toBe('Begin by choosing Create Account and selecting the right type for your use.')
        ->and($faq->category->slug)->toBe('getting-started')
        ->and($faq->is_published)->toBeTrue()
        ->and($faq->display_order)->toBeLessThan($article->display_order)
        ->and(substr_count($faq->body['en'], '<h3>'))->toBe(4)
        ->and(HelpArticle::query()->count())->toBe(count(HelpCopy::ARTICLES) + 1);
});

it('names the root categories and describes them', function (): void {
    seed(CategorySeeder::class);
    Category::query()->where('slug', 'real-estate')->update(['name' => ['ar' => 'عقارات', 'en' => 'Real Estate'], 'description' => null]);
    $cars = Category::query()->where('slug', 'cars')->firstOrFail();
    $old = ['year' => 'Year', 'fuel_type' => 'Fuel'];
    $cars->update(['custom_fields' => array_map(
        static fn (array $field): array => isset($old[$field['key']]) ? [...$field, 'label' => ['ar' => 'x', 'en' => $old[$field['key']]]] : $field,
        $cars->custom_fields ?? [],
    )]);

    runSiteCopyMigration();

    $property = Category::query()->where('slug', 'real-estate')->firstOrFail();
    $labels = collect(Category::query()->where('slug', 'cars')->firstOrFail()->custom_fields)->pluck('label.en', 'key');

    expect($property->name)->toBe(CategoryCopy::ROOTS['real-estate']['name'])
        ->and($property->name['en'])->toBe('Property')
        ->and($property->description['en'] ?? '')->not->toBe('')
        ->and(Category::query()->where('slug', 'business-and-industrial')->firstOrFail()->name['en'])->toBe('Business & Industry')
        ->and($labels['year'])->toBe('Model year')
        ->and($labels['fuel_type'])->toBe('Fuel type');
});

it('forgets the cached CMS and help lists', function (): void {
    Cache::put('pages.list', ['stale'], 3600);
    Cache::put('pages.show.about', ['stale'], 3600);
    Cache::put('help.categories', ['stale'], 3600);

    runSiteCopyMigration();

    expect(Cache::has('pages.list'))->toBeFalse()
        ->and(Cache::has('pages.show.about'))->toBeFalse()
        ->and(Cache::has('help.categories'))->toBeFalse();
});
