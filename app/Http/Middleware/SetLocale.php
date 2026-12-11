<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /** @var array<int, string> */
    public const SUPPORTED = ['en', 'fr', 'es'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->cookie('locale', $request->session()->get('locale', config('app.locale', 'en')));

        if (is_string($locale) && in_array($locale, self::SUPPORTED, true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
