<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\AdminMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => AdminMiddleware::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'midtrans/notification',
            'payment/*/webhook',
            'payment/midtrans/webhook',
            'payment/flip/webhook',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Illuminate\Session\TokenMismatchException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Sesi Anda telah berakhir. Silakan muat ulang halaman.',
                ], 419);
            }

            // Jangan tampilkan halaman error 419 atau mengarahkan pengguna ke /logout.
            // Token yang tidak valid tidak boleh di-bypass; arahkan ke halaman aman
            // agar pengguna dapat memuat ulang halaman dan mengirim form dengan token baru.
            return redirect()->route('home')
                ->with('error', 'Sesi atau token keamanan telah kedaluwarsa. Silakan buka kembali halaman dan coba lagi.');
        });
    })->create();
