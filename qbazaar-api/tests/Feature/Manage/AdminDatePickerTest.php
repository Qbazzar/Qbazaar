<?php

declare(strict_types=1);

use App\Models\Page;
use App\Models\User;
use App\Services\Finance\Revenue\RevenueRange;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    app()->setLocale('ar');
});

afterEach(fn () => Carbon::setTestNow());

it('renders a labelled trigger with a hidden ISO input and the limits', function (): void {
    $this->blade('<x-admin.date-picker name="starts_on" label="تاريخ البدء" value="2026-12-19" min="2026-01-01" max="2026-12-31" required />')
        ->assertSee('data-dp-mode="date"', false)
        ->assertSee('data-dp-min="2026-01-01"', false)
        ->assertSee('data-dp-max="2026-12-31"', false)
        ->assertSee('<input type="hidden" name="starts_on" value="2026-12-19" data-dp-input required>', false)
        ->assertSee('<label for="starts_on"', false)
        ->assertSee('تاريخ البدء')
        ->assertSee('aria-haspopup="dialog"', false);
});

it('renders a datetime picker that keeps the Y-m-d\TH:i value', function (): void {
    $this->blade('<x-admin.date-picker name="published_at" mode="datetime" label="تاريخ النشر" value="2026-12-19T14:35" />')
        ->assertSee('data-dp-mode="datetime"', false)
        ->assertSee('name="published_at" value="2026-12-19T14:35"', false);
});

it('renders a linked range with one hidden input per end', function (): void {
    $this->blade('<x-admin.date-picker name="from" label="من" value="2026-12-01" to-name="to" to-label="إلى" to-value="2026-12-19" />')
        ->assertSee('data-dp-mode="range"', false)
        ->assertSee('name="from" value="2026-12-01"', false)
        ->assertSee('name="to" value="2026-12-19"', false)
        ->assertSee('<label for="to"', false);
});

it('keeps the revenue period form field names and ISO values', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create()->assignRole('super_admin');

    actingAs($admin)->get(route('admin.finance.revenue.index', ['period' => 'custom', 'from' => '2026-09-01', 'to' => '2026-09-30']))
        ->assertOk()
        ->assertSee('name="from" value="2026-09-01"', false)
        ->assertSee('name="to" value="2026-09-30"', false)
        ->assertSee('data-dp-mode="range"', false);
});

it('limits the revenue range to the Qatar date and the server span', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create()->assignRole('super_admin');
    // 22:30 UTC is already the next day in Qatar.
    Carbon::setTestNow('2026-12-19 22:30:00');

    actingAs($admin)->get(route('admin.finance.revenue.index'))
        ->assertOk()
        ->assertSee('data-dp-max="2026-12-20"', false)
        ->assertSee('data-dp-today="2026-12-20"', false)
        ->assertSee('data-dp-max-span="' . (RevenueRange::MAX_CUSTOM_DAYS - 1) . '"', false);
});

it('keeps aria-required and aria-invalid off the trigger button', function (): void {
    $html = $this->blade('<x-admin.date-picker name="starts_on" label="تاريخ" required />')->__toString();

    expect($html)->not->toContain('aria-required')->not->toContain('aria-invalid');
});

it('renders the server value already formatted, never as a raw ISO string', function (): void {
    $this->blade('<x-admin.date-picker name="starts_on" label="تاريخ" value="2026-12-19" />')
        ->assertSee('19 ديسمبر 2026')
        ->assertDontSee('>2026-12-19<', false);
});

it('keeps the page form published_at field and value format', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create()->assignRole('super_admin');
    $page = Page::query()->create([
        'slug' => 'date-picker-page',
        'title' => ['ar' => 'صفحة', 'en' => 'Page'],
        'body' => ['ar' => '<p>نص</p>', 'en' => '<p>Body</p>'],
        'meta_description' => ['ar' => 'وصف', 'en' => 'Description'],
        'display_order' => 1,
        'is_published' => true,
        'published_at' => '2026-12-19 14:35:00',
    ]);

    actingAs($admin)->get(route('admin.pages.edit', $page))
        ->assertOk()
        ->assertSee('name="published_at" value="2026-12-19T14:35"', false)
        ->assertSee('data-dp-mode="datetime"', false);
});

it('ships every date picker string in both languages', function (): void {
    $keys = ['placeholder', 'required', 'prev', 'next', 'today', 'clear', 'done', 'hour', 'minute', 'last_7d', 'last_30d', 'this_month', 'last_month'];

    foreach (['ar', 'en'] as $locale) {
        $strings = trans('admin.datepicker', [], $locale);
        foreach ($keys as $key) {
            expect($strings)->toHaveKey($key);
            expect($strings[$key])->toBeString()->not->toBe('');
        }
    }
});
