<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts which scripts the admin panel runs: only tags carrying this
 * request's nonce, and whatever those load. The other dashboards on this host
 * (Pulse, Horizon, Telescope, Swagger) live outside /admin and are not covered.
 *
 * Must run inside SetSecurityHeaders, which leaves a policy already set alone.
 */
class SetAdminContentSecurityPolicy
{
    public const OFF = 'off';

    public const REPORT_ONLY = 'report-only';

    public function handle(Request $request, Closure $next): Response
    {
        // Anything but the two named modes enforces, so a typo never drops the policy.
        $mode = strtolower(trim((string) config('qbazaar.admin.csp_mode')));

        if ($mode === self::OFF || ! $request->is('admin', 'admin/*')) {
            return $next($request);
        }

        // Set before rendering: Blade and @vite read it while building the page.
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        if ($this->acceptsPolicy($response)) {
            $this->apply($response, $mode, $nonce);
        }

        return $response;
    }

    private function acceptsPolicy(Response $response): bool
    {
        return ! $response->headers->has('Content-Security-Policy')
            && str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html');
    }

    private function apply(Response $response, string $mode, string $nonce): void
    {
        $policy = implode('; ', [
            "script-src 'self' 'nonce-{$nonce}' 'strict-dynamic'",
            "object-src 'none'",
            "base-uri 'self'",
            $this->formAction(),
        ]);

        if ($mode === self::REPORT_ONLY) {
            // Browsers ignore frame-ancestors here, so SetSecurityHeaders keeps enforcing it.
            $response->headers->set('Content-Security-Policy-Report-Only', $policy);

            return;
        }

        $response->headers->set('Content-Security-Policy', $policy . "; frame-ancestors 'self'");
    }

    /**
     * Browsers apply form-action to redirects too, and impersonation posts a
     * form that ends on the web app.
     */
    private function formAction(): string
    {
        $url = parse_url((string) config('qbazaar.web_url'));

        if (! isset($url['scheme'], $url['host'])) {
            return "form-action 'self'";
        }

        $port = isset($url['port']) ? ':' . $url['port'] : '';

        return "form-action 'self' {$url['scheme']}://{$url['host']}{$port}";
    }
}
