<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Baseline browser protections for every response the API host sends: the
 * JSON API, the admin panel and the files PHP streams.
 *
 * HTML pages may be framed only by the API host itself, so no other site,
 * a sibling subdomain included, can frame the admin panel. Other responses
 * keep their framing as is: browser PDF viewers can refuse a framing policy.
 * A header a response already sets is left alone.
 */
class SetSecurityHeaders
{
    public const HSTS = 'max-age=31536000; includeSubDomains';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $this->setDefault($headers, 'Referrer-Policy', 'strict-origin-when-cross-origin');

        if ($this->isHtml($headers)) {
            $this->setDefault($headers, 'X-Frame-Options', 'SAMEORIGIN');
            $this->setDefault($headers, 'Content-Security-Policy', "frame-ancestors 'self'");
        }

        // Browsers ignore it over plain HTTP, where local development runs.
        if ($request->isSecure()) {
            $this->setDefault($headers, 'Strict-Transport-Security', self::HSTS);
        }

        return $response;
    }

    private function isHtml(ResponseHeaderBag $headers): bool
    {
        return str_starts_with(strtolower((string) $headers->get('Content-Type')), 'text/html');
    }

    private function setDefault(ResponseHeaderBag $headers, string $name, string $value): void
    {
        if (! $headers->has($name)) {
            $headers->set($name, $value);
        }
    }
}
