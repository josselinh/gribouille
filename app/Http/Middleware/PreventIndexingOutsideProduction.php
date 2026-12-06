<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Asks search engines not to index nor follow any response outside production, so that the staging copy of the site
 * never shows up in their results instead of the real one.
 */
class PreventIndexingOutsideProduction
{
    public const HEADER = 'X-Robots-Tag';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! App::isProduction()) {
            $response->headers->set(self::HEADER, 'noindex, nofollow');
        }

        return $response;
    }
}
