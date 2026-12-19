<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    config(['app.debug' => false]);
    foreach ([401, 403, 405, 419, 429, 500, 503] as $code) {
        Route::get('/admin/_err/' . $code, fn () => abort($code, 'secret-detail', $code === 429 ? ['Retry-After' => '30'] : []));
    }
    Route::get('/admin/_err/boom', fn () => throw new RuntimeException('secret-sql-detail /var/www/app'));
});

dataset('codes', [401, 403, 404, 405, 419, 429, 500, 503]);

it('renders each code with its status and Arabic title', function (int $code): void {
    $path = $code === 404 ? '/admin/_err/missing' : '/admin/_err/' . $code;
    $title = __('errors.pages.' . $code . '.title', [], 'ar');

    get($path, ['Accept' => 'text/html'])
        ->assertStatus($code)
        ->assertSee($title)
        ->assertSee('dir="rtl"', false)
        ->assertSee('<h1>', false)
        ->assertDontSee('secret-detail');
})->with('codes');

it('renders each code in English on request', function (int $code): void {
    $path = ($code === 404 ? '/admin/_err/missing' : '/admin/_err/' . $code) . '?lang=en';

    get($path, ['Accept' => 'text/html'])
        ->assertStatus($code)
        ->assertSee(__('errors.pages.' . $code . '.title', [], 'en'))
        ->assertSee('dir="ltr"', false);
})->with('codes');

it('shows the Retry-After hint on 429', function (): void {
    get('/admin/_err/429?lang=en', ['Accept' => 'text/html'])
        ->assertStatus(429)
        ->assertSee('30 seconds');
});

it('keeps the JSON envelope for a missing API route', function (): void {
    getJson('/api/v1/definitely-missing')
        ->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonStructure(['error' => ['code', 'message_key', 'message', 'details', 'request_id']]);
});

it('keeps JSON for an admin URL asked as JSON', function (): void {
    getJson('/admin/_err/missing')->assertNotFound()->assertJsonPath('success', false);
});

it('hides exception details on a server error', function (): void {
    $response = get('/admin/_err/boom', ['Accept' => 'text/html']);

    $response->assertStatus(500)
        ->assertSee(__('errors.pages.500.title', [], 'ar'))
        ->assertDontSee('secret-sql-detail')
        ->assertDontSee('/var/www')
        ->assertDontSee('RuntimeException')
        ->assertDontSee(app()->version());
});

it('renders the 500 view with no database and no Vite manifest', function (): void {
    config(['database.default' => 'missing-connection', 'cache.default' => 'missing-store', 'session.driver' => 'missing']);

    request()->query->set('lang', 'ar');
    $html = view('errors.500')->render();

    expect($html)->toContain(__('errors.pages.500.title', [], 'ar'))
        ->and($html)->toContain('<h1>')
        ->and($html)->not->toContain('/build/assets');
});

it('renders the 503 view during maintenance mode', function (): void {
    Artisan::call('down');
    try {
        get('/admin/login', ['Accept' => 'text/html'])
            ->assertStatus(503)
            ->assertSee(__('errors.pages.503.title', [], 'ar'))
            ->assertDontSee('href="', false);
    } finally {
        Artisan::call('up');
    }
});
