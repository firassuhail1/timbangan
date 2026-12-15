<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \App\Http\Middleware\Role::class,
            'idle' => \App\Http\Middleware\IdleLogout::class,
            'touch.lock' => \App\Http\Middleware\TouchDeviceLock::class,
            'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
            'single.session' => \App\Http\Middleware\EnsureSingleSession::class,
        ]);
        $middleware->append(\App\Http\Middleware\ObfuscateHtmlMiddleware::class);
        $middleware->append(\App\Http\Middleware\IdleLogout::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null; // error lain tetap seperti biasa
            }

            // \Illuminate\Support\Facades\Log::warning('419', [
            //     'url'          => $request->path(),
            //     'kirim_cookie' => $request->hasCookie(config('session.cookie')),
            //     'ip'           => $request->ip(),
            // ]);

            if ($request->expectsJson()) {
                return null; // request AJAX tidak diubah
            }

            return redirect()->route('login')
                ->withInput($request->only('username', 'esp_id'))
                ->with('error', 'Halaman sudah kedaluwarsa. Silakan coba lagi.');
        });
    })->create();
