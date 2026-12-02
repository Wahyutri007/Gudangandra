<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Ngrok terminates HTTPS before forwarding to the local HTTP server.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->alias(['active'=>\App\Http\Middleware\ActiveUser::class]);
        $middleware->web(append:[\App\Http\Middleware\PrivateResponse::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
