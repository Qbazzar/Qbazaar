<?php

declare(strict_types=1);

use App\Models\Page;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    app()->setLocale('ar');
});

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
    $keys = ['placeholder', 'prev', 'next', 'today', 'clear', 'done', 'hour', 'minute', 'last_7d', 'last_30d', 'this_month', 'last_month'];

    foreach (['ar', 'en'] as $locale) {
        $strings = trans('admin.datepicker', [], $locale);
        foreach ($keys as $key) {
            expect($strings)->toHaveKey($key);
            expect($strings[$key])->toBeString()->not->toBe('');
        }
    }
});
