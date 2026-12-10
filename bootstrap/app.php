<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            'demo.readonly' => \App\Http\Middleware\DemoReadOnly::class,
        ]);
        $middleware->append(\Bepsvpt\SecureHeaders\SecureHeadersMiddleware::class);
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->statefulApi();
        // Por defecto (VPS) nginx en la misma máquina termina HTTPS: solo se
        // confía en sus encabezados X-Forwarded-*. En Railway el proxy no es
        // local, así que allí se define TRUSTED_PROXIES=*.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '127.0.0.1'));
    })
->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, Request $request) {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => 'No autenticado.'], 401);
        }
    });

    $exceptions->shouldRenderJsonWhen(
        fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
    );
})->create();
