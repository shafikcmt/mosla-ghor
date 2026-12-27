<?php

namespace App\Http\Middleware;

use App\Support\MarketingSource;
use App\Support\MetaPixel;
use App\Support\VisitLogger;
use Illuminate\Support\Str;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remembers the last UTM-tagged landing in a first-party cookie (`ms_attr`, 30 days)
 * so orders and enquiries can be attributed to their marketing source.
 * No IP / contact data is stored. Failures are silent.
 *
 * Also gives a new visitor Meta's own first-party ids (`_fbp`, and `_fbc` after an ad click) before
 * the page renders: fbevents.js keeps existing ones, so the first ViewContent sent by the server
 * already carries the same ids as the browser copy.
 */
class CaptureMarketingSource
{
    public function handle(Request $request, Closure $next): Response
    {
        $metaCookies = $this->prepareMetaCookies($request);
        $response = $next($request);

        try {
            foreach ($metaCookies as $cookie) {
                $response->headers->setCookie($cookie);
            }
            if (! self::shouldTrack($request)) {
                return $response;
            }
            $utm = MarketingSource::utmFromQuery($request->query());
            if (! $utm) {
                return $response;
            }

            $referrer = MarketingSource::cleanHost(parse_url((string) $request->headers->get('referer'), PHP_URL_HOST) ?: null);
            if ($referrer === MarketingSource::cleanHost($request->getHost())) {
                $referrer = null;
            }

            $payload = $utm + [
                'landing_path'  => MarketingSource::cleanPath($request->getPathInfo()) ?? '/',
                'referrer_host' => $referrer,
                'captured_at'   => now()->toIso8601String(),
            ];

            $response->headers->setCookie(new Cookie(
                MarketingSource::COOKIE,
                json_encode($payload, JSON_UNESCAPED_UNICODE),
                now()->addDays(30),
                '/',
                null,
                $request->isSecure(),
                true,
                false,
                Cookie::SAMESITE_LAX,
            ));
        } catch (\Throwable $e) {
            // Tracking must never break a page.
        }

        // Anonymous visit logging is independent: a failure here must not drop the attribution cookie.
        try {
            if (isset($utm, $payload)) {
                $this->prepareVisit($request, $response, $payload);
            }
        } catch (\Throwable $e) {
            // fail silently
        }

        return $response;
    }

    /** @return Cookie[] new Meta ids, also put on the current request so MetaCapi::userData() sees them */
    private function prepareMetaCookies(Request $request): array
    {
        $cookies = [];
        try {
            if (! self::shouldTrack($request) || ! MetaPixel::active() || MetaPixel::platformIds() === []) {
                return [];
            }
            $new = [];
            $now = (int) (microtime(true) * 1000);
            if (! $request->cookies->get('_fbp')) {
                $new['_fbp'] = 'fb.1.'.$now.'.'.random_int(1000000000, 9999999999);
            }
            $clid = $request->query('fbclid');
            if (is_string($clid) && preg_match('/^[\w\-]{1,500}$/', $clid) && ! str_ends_with((string) $request->cookies->get('_fbc'), '.'.$clid)) {
                $new['_fbc'] = 'fb.1.'.$now.'.'.$clid;
            }
            // Same scope as fbevents.js (the whole domain), so there is only ever one copy.
            $host = preg_replace('/^www\./', '', $request->getHost());
            $domain = str_contains($host, '.') && ! filter_var($host, FILTER_VALIDATE_IP) ? '.'.$host : null;
            foreach ($new as $name => $value) {
                $request->cookies->set($name, $value);
                $cookies[] = new Cookie($name, $value, now()->addDays(90), '/', $domain, $request->isSecure(), false, false, Cookie::SAMESITE_LAX);
            }
        } catch (\Throwable $e) {
            // Tracking must never break a page.
        }

        return $cookies;
    }

    /** Runs after the response has been sent; inserts the row stashed by prepareVisit(). */
    public function terminate(Request $request, Response $response): void
    {
        try {
            $row = $request->attributes->get('ms_visit');
            if (is_array($row)) {
                VisitLogger::record($row);
            }
        } catch (\Throwable $e) {
            // A logging failure can never break a page.
        }
    }

    private function prepareVisit(Request $request, Response $response, array $payload): void
    {
        $ua = (string) $request->userAgent();
        if (! VisitLogger::enabled() || VisitLogger::isBot($ua)) {
            return;
        }
        // Same exclusions as the Meta Pixel: META_EXCLUDE_IPS and logged-in admins.
        if (! MetaPixel::trackingAllowed()) {
            return;
        }

        $visitorId = $request->cookie(VisitLogger::COOKIE);
        if (! VisitLogger::validVisitorId($visitorId)) {
            $visitorId = (string) Str::uuid();
            $response->headers->setCookie(new Cookie(
                VisitLogger::COOKIE, $visitorId, now()->addDays(180), '/', null,
                $request->isSecure(), true, false, Cookie::SAMESITE_LAX,
            ));
        }

        $request->attributes->set('ms_visit', [
            'visitor_id'    => strtolower($visitorId),
            'utm_source'    => $payload['utm_source'] ?? null,
            'utm_medium'    => $payload['utm_medium'] ?? null,
            'utm_campaign'  => $payload['utm_campaign'] ?? null,
            'utm_content'   => $payload['utm_content'] ?? null,
            'utm_term'      => $payload['utm_term'] ?? null,
            'landing_path'  => $payload['landing_path'],
            'referrer_host' => $payload['referrer_host'] ?? null,
            'device'        => VisitLogger::device($ua),
        ]);
    }

    /** GET, non-AJAX, public storefront pages only. */
    public static function shouldTrack(Request $request): bool
    {
        if (! $request->isMethod('GET') || $request->ajax() || $request->expectsJson()) {
            return false;
        }
        $path = trim($request->getPathInfo(), '/');
        if (preg_match('#^(admin|vendor|api|feeds|storage|build|icons|images|livewire|invoice|wholesale-invoice|v|order|checkout|account|set-password|track-order)(/|$)#i', $path)) {
            return false;
        }
        if (in_array($path, ['sitemap.xml', 'robots.txt', 'up'], true)) {
            return false;
        }
        // asset-like paths (file extension on the last segment)
        if (preg_match('/\.[A-Za-z0-9]{2,5}$/', $path)) {
            return false;
        }

        return true;
    }
}
