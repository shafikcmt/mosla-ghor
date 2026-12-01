<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Collapses host/scheme duplicates (http://, www.) onto the APP_URL host with a 301,
 * so Google sees ONE site. Loop-safe by design:
 *  - only GET/HEAD, never on localhost / when APP_URL is plain http;
 *  - www ↔ non-www is decided by Host only;
 *  - http → https only when the proxy EXPLICITLY says the visitor used http
 *    (X-Forwarded-Proto: http / Cloudflare CF-Visitor), never from a missing header.
 * Turn off with SEO_CANONICAL_REDIRECT=false in .env.
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.seo_canonical_redirect', true)
            || ! in_array($request->getMethod(), ['GET', 'HEAD'], true)
            || $request->is('up')) {
            return $next($request);
        }

        $app = parse_url((string) config('app.url')) ?: [];
        $canonHost = strtolower((string) ($app['host'] ?? ''));
        $canonScheme = strtolower((string) ($app['scheme'] ?? 'http'));
        if ($canonHost === '' || $canonHost === 'localhost' || filter_var($canonHost, FILTER_VALIDATE_IP)) {
            return $next($request);
        }

        $host = strtolower($request->getHost());
        $bare = preg_replace('/^www\./', '', $canonHost);
        $hostIsVariant = $host !== $canonHost && ($host === $bare || $host === 'www.'.$bare);

        $proto = strtolower((string) $request->headers->get('X-Forwarded-Proto'));
        $cfVisitor = (string) $request->headers->get('CF-Visitor');
        $visitorUsedHttp = $proto === 'http' || str_contains($cfVisitor, '"scheme":"http"');
        $needsHttps = $canonScheme === 'https' && $visitorUsedHttp;

        if (! $hostIsVariant && ! $needsHttps) {
            return $next($request);
        }

        return redirect()->to($canonScheme.'://'.$canonHost.$request->getRequestUri(), 301);
    }
}
