<?php

declare(strict_types=1);

use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\seed;
use function Pest\Laravel\withoutVite;
use function Pest\Laravel\withVite;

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

function nonceIn(?string $policy): string
{
    preg_match("/'nonce-([^']+)'/", (string) $policy, $match);

    return $match[1] ?? '';
}

/** @return array<int, string> */
function tagsWithoutNonce(string $html, string $tags, ?string $policy): array
{
    preg_match_all($tags, $html, $found);

    return preg_grep('/nonce="' . preg_quote(nonceIn($policy), '/') . '"/', $found[0], PREG_GREP_INVERT) ?: [];
}

it('sends a strict script policy with the login page', function (): void {
    $response = get('/admin/login')->assertOk();
    $nonce = nonceIn($response->headers->get('Content-Security-Policy'));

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
    $nonce = nonceIn($response->headers->get('Content-Security-Policy'));
    preg_match_all('/<script\b[^>]*>/i', $html, $scripts);

    expect($nonce)->not->toBe('')
        ->and($scripts[0])->not->toBeEmpty()
        ->and(preg_grep('/nonce="' . preg_quote($nonce, '/') . '"/', $scripts[0], PREG_GREP_INVERT))->toBe([])
        ->and($html)->not->toMatch('/\son[a-z]+\s*=\s*["\']/i')
        ->and($html)->not->toContain('javascript:');
})->with([
    'dashboard' => '/admin',
    'users list' => '/admin/users',
    'user detail' => '/admin/users/{user}',
    'settings' => '/admin/settings',
]);

it('uses a new nonce for each request', function (): void {
    expect(nonceIn(get('/admin/login')->headers->get('Content-Security-Policy')))->not->toBe(nonceIn(get('/admin/login')->headers->get('Content-Security-Policy')));
});

it('covers admin pages that match no route', function (): void {
    expect(nonceIn(get('/admin/no-such-page')->assertNotFound()->headers->get('Content-Security-Policy')))->not->toBe('');
});

it('leaves no admin template with a script the policy would block', function (): void {
    $files = [
        ...File::allFiles(resource_path('views/admin')),
        ...File::allFiles(resource_path('views/components')),
        ...File::allFiles(resource_path('views/errors')),
    ];

    $unnonced = '/<script(?![^>]*\snonce="\{\{ Vite::cspNonce\(\) \}\}")[\s>]/i';

    foreach ($files as $file) {
        $source = $file->getContents();
        $path = $file->getRelativePathname();

        expect(preg_match($unnonced, $source))->toBe(0, $path)
            ->and(preg_match('/\son[a-z]+\s*=\s*["\']/i', $source))->toBe(0, $path)
            ->and(stripos($source, 'javascript:'))->toBeFalse($path);
    }
});

it('puts the nonce on the tags @vite renders from the dev server', function (): void {
    withVite();
    $hot = tempnam(sys_get_temp_dir(), 'vite-hot');
    File::put($hot, 'http://vite.example.test:5173');
    Vite::useHotFile($hot);
    actingAs(cspAdmin());

    $response = get('/admin/pages/create')->assertOk();
    File::delete($hot);
    $html = (string) $response->getContent();

    expect($html)->toContain('/resources/js/admin/rich-editor.js')
        ->and($html)->toContain('/resources/js/admin/date-picker.js')
        ->and(tagsWithoutNonce($html, '/<script\b[^>]*>/i', $response->headers->get('Content-Security-Policy')))->toBe([]);
});

it('puts the nonce on built tags and their module preloads', function (): void {
    withVite();
    $public = sys_get_temp_dir() . '/csp-public-' . bin2hex(random_bytes(6));
    File::ensureDirectoryExists($public . '/build');
    File::put($public . '/build/manifest.json', (string) json_encode([
        'resources/css/app.css' => ['src' => 'resources/css/app.css', 'file' => 'assets/app.css'],
        'resources/fonts/noto-kufi-arabic-variable.woff2' => ['src' => 'resources/fonts/noto-kufi-arabic-variable.woff2', 'file' => 'assets/font.woff2'],
        'resources/js/admin/rich-editor.js' => ['src' => 'resources/js/admin/rich-editor.js', 'file' => 'assets/rich-editor.js', 'imports' => ['_shared.js']],
        'resources/js/admin/date-picker.js' => ['src' => 'resources/js/admin/date-picker.js', 'file' => 'assets/date-picker.js'],
        '_shared.js' => ['file' => 'assets/shared.js'],
    ]));
    app()->usePublicPath($public);
    Vite::useHotFile($public . '/no-hot-file');
    actingAs(cspAdmin());

    $response = get('/admin/pages/create')->assertOk();
    File::deleteDirectory($public);
    $html = (string) $response->getContent();
    $policy = $response->headers->get('Content-Security-Policy');

    expect($html)->toContain('assets/rich-editor.js')
        ->and($html)->toContain('assets/date-picker.js')
        ->and($html)->toContain('rel="modulepreload"')
        ->and(tagsWithoutNonce($html, '/<script\b[^>]*>/i', $policy))->toBe([])
        ->and(tagsWithoutNonce($html, '/<link\b[^>]*rel="modulepreload"[^>]*>/i', $policy))->toBe([]);
});

it('enforces for any mode that is not a known way to relax it', function (mixed $mode): void {
    config(['qbazaar.admin.csp_mode' => $mode]);

    $response = get('/admin/login')->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toContain("'strict-dynamic'")
        ->and($response->headers->get('Content-Security-Policy-Report-Only'))->toBeNull();
})->with([
    'empty' => [''],
    'unknown' => ['enforced'],
    'misspelt' => ['report_only'],
    'null' => [null],
    'false' => [false],
]);

it('allows forms to end on the web app only when its origin is usable', function (string $webUrl, string $expected): void {
    config(['qbazaar.web_url' => $webUrl]);

    expect(get('/admin/login')->assertOk()->headers->get('Content-Security-Policy'))->toContain($expected);
})->with([
    'with a port and trailing slash' => ['http://localhost:3000/', "form-action 'self' http://localhost:3000;"],
    'empty' => ['', "form-action 'self';"],
    'no scheme' => ['web.example.test', "form-action 'self';"],
]);

it('only reports violations in report-only mode', function (string $mode): void {
    config(['qbazaar.admin.csp_mode' => $mode]);

    $response = get('/admin/login')->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toBe("frame-ancestors 'self'")
        ->and($response->headers->get('Content-Security-Policy-Report-Only'))->toContain("'strict-dynamic'");
})->with(['report-only', 'Report-Only', ' Report-Only ']);

it('can be switched off', function (string $mode): void {
    config(['qbazaar.admin.csp_mode' => $mode]);

    $response = get('/admin/login')->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toBe("frame-ancestors 'self'")
        ->and($response->headers->get('Content-Security-Policy-Report-Only'))->toBeNull();
})->with(['off', ' OFF ']);

// Pulse, Horizon, Telescope and Swagger run inline scripts of their own.
it('keeps the old policy on HTML outside the panel', function (): void {
    Route::get('/csp-outside-panel', fn () => response('<p>outside</p>', 200, ['Content-Type' => 'text/html']));

    $response = get('/csp-outside-panel')->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toBe("frame-ancestors 'self'")
        ->and($response->headers->get('Content-Security-Policy-Report-Only'))->toBeNull();
});

it('adds no policy to API responses', function (): void {
    $response = getJson('/api/v1/health')->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toBeNull()
        ->and($response->headers->get('Content-Security-Policy-Report-Only'))->toBeNull();
});
