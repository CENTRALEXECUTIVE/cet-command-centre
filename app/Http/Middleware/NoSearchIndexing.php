<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Command Centre (staging.centralexecutivetransfers.co.uk) must never appear in
 * Google: Search Console (6 Dec 2026) showed the staging home page, /widget/book and
 * /my-account getting impressions, competing with the real website. A noindex header
 * on every response keeps it out. (Not robots.txt Disallow: that would stop Google
 * seeing the noindex.) The booking widget is shown INSIDE the live website's pages,
 * which this doesn't affect.
 */
class NoSearchIndexing
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
