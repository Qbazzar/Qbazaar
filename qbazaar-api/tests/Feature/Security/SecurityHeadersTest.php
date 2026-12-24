<?php

declare(strict_types=1);

use App\Http\Middleware\SetSecurityHeaders;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withoutVite;

uses(RefreshDatabase::class);

it('sends the baseline protections with API responses', function (): void {
    $response = getJson('/api/v1/health')->assertOk();

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and($response->headers->get('Strict-Transport-Security'))->toBeNull();
});

it('lets only the API host itself frame the admin pages', function (): void {
    withoutVite();

    $response = get('/admin/login')->assertOk();

    expect($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
        ->and($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin');
});

it('keeps the edge from rewriting admin pages while they stay uncached', function (): void {
    withoutVite();

    $cacheControl = (string) get('/admin/login')->assertOk()->headers->get('Cache-Control');

    expect($cacheControl)->toContain('no-transform')
        ->and($cacheControl)->toContain('no-cache');
});

it('leaves the cache policy of API responses as the endpoint set it', function (): void {
    $cacheControl = (string) getJson('/api/v1/health')->assertOk()->headers->get('Cache-Control');

    expect($cacheControl)->not->toContain('no-transform');
});

it('tells browsers to stay on HTTPS once a request arrives over it', function (): void {
    $response = getJson('https://localhost/api/v1/health')->assertOk();

    expect($response->headers->get('Strict-Transport-Security'))->toBe(SetSecurityHeaders::HSTS);
});
