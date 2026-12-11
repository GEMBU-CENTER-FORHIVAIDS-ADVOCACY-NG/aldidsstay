<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveHotelContext;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetTeamUrlDefaults;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Provider callbacks are signed by the gateway, not by a Laravel session.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);

        // Must run before SubstituteBindings so hotel-scoped route model binding
        // sees the active hotel context.
        $middleware->insertBeforeInGroup(
            'web',
            SubstituteBindings::class,
            ResolveHotelContext::class,
        );

        $middleware->insertBeforeInGroup(
            'api',
            SubstituteBindings::class,
            ResolveHotelContext::class,
        );

        $middleware->alias([
            'hotel.api.key' => \App\Http\Middleware\EnsureHotelApiKey::class,
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            SetLocale::class,
            SecurityHeaders::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SetTeamUrlDefaults::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $exception, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return null;
            }

            // Let redirects, validation errors and auth challenges flow
            // through their normal handling untouched.
            if ($exception instanceof AuthenticationException
                || $exception instanceof ValidationException
                || $exception instanceof HttpResponseException) {
                return null;
            }

            $isHttpException = $exception instanceof HttpExceptionInterface;
            $status = $isHttpException ? $exception->getStatusCode() : 500;

            $allowed = $isHttpException ? [403, 404, 419, 429, 503] : [500];

            if (! in_array($status, $allowed, true)) {
                return null;
            }

            return Inertia::render('error', [
                'status' => $status,
            ])->toResponse($request)->setStatusCode($status);
        });
    })->create();
