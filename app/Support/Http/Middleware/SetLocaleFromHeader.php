<?php

namespace App\Support\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Picks the error-message language from Accept-Language (e.g. "ar", "ar-SY", "en-US,en;q=0.9"). */
class SetLocaleFromHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = config('app.supported_locales', ['ar', 'en']);
        $preferred = $request->getPreferredLanguage($supported);

        if ($preferred !== null && $request->headers->has('Accept-Language')) {
            app()->setLocale($preferred);
        }

        $response = $next($request);
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }
}
