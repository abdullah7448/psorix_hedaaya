<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Cookies written by Meta Pixel / our JS are plain values, not Laravel-encrypted.
        $middleware->encryptCookies(except: ['_fbp', '_fbc', 'hh_vid', 'hh_fbc', 'hh_consent', 'hh_id']);

        // Server copies of Pixel events: a page left open until its session ended must still be able to send them.
        // The controller only accepts events for pages of this site, and never a Purchase.
        $middleware->preventRequestForgery(except: ['t/event']);

        // Trusted proxies (Cloudflare): config/trustedproxy.php. Only the visitor's IP and https are taken from them.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
