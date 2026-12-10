<?php

use App\Http\Middleware\EnsureUserHasWorkspace;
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
        $middleware->preventRequestForgery(except: ['api/public/*']);
        $middleware->alias(['workspace' => EnsureUserHasWorkspace::class]);
        // Страницу входа отдаёт Vue Router, именованного маршрута login нет.
        $middleware->redirectGuestsTo('/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            // Счёт на оплату открывают в браузере как страницу: ему нужны обычные ответы, а не JSON.
            fn (Request $request) => ($request->is('api/*') && ! $request->routeIs('workspace.tariff.payments.invoice')) || $request->expectsJson(),
        );
    })->create();
