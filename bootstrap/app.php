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

            // Logout tetap harus bisa diselesaikan meskipun sesi/token CSRF sudah
            // kedaluwarsa. Logout hanya mengakhiri sesi saat ini; tidak membuka akses
            // ke aksi lain dan tidak menonaktifkan proteksi CSRF untuk route lain.
            if ($request->isMethod('POST') && $request->routeIs('logout')) {
                \Illuminate\Support\Facades\Auth::guard('web')->logout();

                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                return redirect()->route('home')
                    ->with('success', 'Anda berhasil keluar dari akun.');
            }

            return redirect()->route('home')
                ->with('error', 'Sesi atau token keamanan telah kedaluwarsa. Silakan buka kembali halaman dan coba lagi.');
        });
    })->create();
