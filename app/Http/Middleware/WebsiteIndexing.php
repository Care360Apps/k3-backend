<?php

namespace App\Http\Middleware;

use App\Support\PublicWebsiteSeo;
use Closure;
use Illuminate\Http\Request;

final class WebsiteIndexing
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        // Fail closed on every web response except successful explicitly public pages.
        if ($response->getStatusCode() !== 200 || PublicWebsiteSeo::metadata($request) === null) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
        return $response;
    }
}
