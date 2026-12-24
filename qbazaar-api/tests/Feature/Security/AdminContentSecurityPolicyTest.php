<?php

declare(strict_types=1);

use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\seed;
use function Pest\Laravel\withoutVite;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    withoutVite();
    config(['scout.driver' => null, 'qbazaar.web_url' => 'https://web.example.test/ar']);
    seed(RolesAndPermissionsSeeder::class);
});

function cspAdmin(): User
{
    return User::factory()->create(['status' => UserStatus::ACTIVE])->assignRole('super_admin');
}

/** @param  TestResponse<Response>  $response */
function headerNonce(TestResponse $response): string
{
    preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $match);

    return $match[1] ?? '';
}

it('sends a strict script policy with the login page', function (): void {
    $response = get('/admin/login')->assertOk();
    $nonce = headerNonce($response);

    expect($nonce)->not->toBe('')
        ->and($response->headers->get('Content-Security-Policy'))->toBe(
            "script-src 'self' 'nonce-{$nonce}' 'strict-dynamic'; object-src 'none'; base-uri 'self'; "
            . "form-action 'self' https://web.example.test; frame-ancestors 'self'",
        );
});

it('puts the header nonce on every script of the panel pages', function (string $path): void {
    $admin = cspAdmin();
    actingAs($admin);

    $response = get(str_replace('{user}', (string) $admin->id, $path))->assertOk();
    $html = (string) $response->getContent();
    $nonce = headerNonce($response);
    preg_match_all('/<script\b[^>]*>/i', $html, $scripts);

    expect($nonce)->not->toBe('')
        ->and($scripts[0])->not->toBeEmpty()
        ->and(preg_grep('/nonce="' . preg_quote($nonce, '/') . '"/', $scripts[0], PREG_GREP_INVERT))->toBe([])
        ->and($html)->not->toMatch('/<[a-z][^<>]*\son[a-z]+\s*=/i')
        ->and($html)->not->toContain('javascript:');
})->with([
    'dashboard' => '/admin',
    'users list' => '/admin/users',
    'user detail' => '/admin/users/{user}',
    'settings' => '/admin/settings',
]);

it('uses a new nonce for each request', function (): void {
    expect(headerNonce(get('/admin/login')))->not->toBe(headerNonce(get('/admin/login')));
});

it('covers admin pages that match no route', function (): void {
    expect(headerNonce(get('/admin/no-such-page')->assertNotFound()))->not->toBe('');
});

it('leaves no admin template with a script the policy would block', function (): void {
    $files = [
        ...File::allFiles(resource_path('views/admin')),
        ...File::allFiles(resource_path('views/components')),
        ...File::allFiles(resource_path('views/errors')),
    ];

    foreach ($files as $file) {
        $source = $file->getContents();

        expect(preg_match('/<script(?![^>]*nonce=)[\s>]/i', $source))->toBe(0, $file->getRelativePathname())
            ->and(preg_match('/\son(click|change|submit|input|load|error|key\w+|focus|blur|mouse\w+|toggle)\s*=/i', $source))->toBe(0, $file->getRelativePathname());
    }
});

it('only reports violations in report-only mode', function (): void {
    config(['qbazaar.admin.csp_mode' => 'report-only']);

    $response = get('/admin/login')->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toBe("frame-ancestors 'self'")
        ->and($response->headers->get('Content-Security-Policy-Report-Only'))->toContain("'strict-dynamic'");
});

it('can be switched off', function (): void {
    config(['qbazaar.admin.csp_mode' => 'off']);

    $response = get('/admin/login')->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toBe("frame-ancestors 'self'")
        ->and($response->headers->get('Content-Security-Policy-Report-Only'))->toBeNull();
});

it('adds no policy to API responses', function (): void {
    $response = getJson('/api/v1/health')->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toBeNull()
        ->and($response->headers->get('Content-Security-Policy-Report-Only'))->toBeNull();
});
