<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The web app's server refreshes sessions for browsers, so those requests
 * reach the API from the web server's own address. Left alone, every web
 * visitor would share one per-IP rate-limit bucket and every session would
 * be recorded at the server's address.
 *
 * When the request carries the key both apps share (qbazaar.auth.web_proxy_key),
 * the visitor address the web server forwards becomes the request's address.
 * Without a configured key, or with a wrong one, nothing changes.
 *
 * Record checks made while a page renders carry the key but no visitor
 * address (the page is cached and cannot depend on the visitor). They are
 * flagged as coming from the web server itself, so the throttle can count
 * them apart from the web server's other reads.
 */
final class TrustWebAppClientAddress
{
    public const KEY_HEADER = 'X-Web-Proxy-Key';

    public const CLIENT_IP_HEADER = 'X-Web-Client-IP';

    public const SERVER_ATTRIBUTE = 'web_app_server';

    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) config('qbazaar.auth.web_proxy_key');
        $presented = (string) $request->headers->get(self::KEY_HEADER);
        $clientIp = (string) $request->headers->get(self::CLIENT_IP_HEADER);

        $request->headers->remove(self::KEY_HEADER);

        if ($key === '' || ! hash_equals($key, $presented)) {
            return $next($request);
        }

        if (filter_var($clientIp, FILTER_VALIDATE_IP) !== false) {
            $request->server->set('REMOTE_ADDR', $clientIp);
            $request->headers->remove('X-Forwarded-For');
        } else {
            $request->attributes->set(self::SERVER_ATTRIBUTE, true);
        }

        return $next($request);
    }
}
