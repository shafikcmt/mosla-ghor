<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps utility / private pages (login, checkout, tracking, account, vendor, admin …)
 * out of Google's index with an `X-Robots-Tag: noindex, follow` header.
 *
 * Deliberately header-based and NOT paired with a robots.txt Disallow: Google must be
 * able to crawl the page to see the noindex. Public pages (home, product detail,
 * /wholesale/products/{slug}, legal, FAQ) are never matched here.
 */
class NoindexUtilityPages
{
    /** Request::is() patterns (no leading slash). */
    public const PATTERNS = [
        'login', 'login/*', 'register', 'auth/*', 'set-password/*',
        'account', 'account/*', 'customer', 'customer/*',
        'checkout', 'checkout/*', 'order', 'order/*',
        'invoice/*', 'wholesale-invoice/*', 'v/*',
        'track-order',
        'wholesale/enquiry-bag', 'wholesale/variants',
        'cart/*', 'address/*', 'meta/*', 'paykari-combo/*',
        'vendor', 'vendor/*', 'admin', 'admin/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->is(...self::PATTERNS) && ! $response->headers->has('X-Robots-Tag')) {
            $response->headers->set('X-Robots-Tag', 'noindex, follow');
        }

        return $response;
    }
}
