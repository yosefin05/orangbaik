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

        $middleware->web(append: [
            \App\Http\Middleware\TrackPublicTraffic::class,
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

                return response()->view('errors.419', [], 419);
            }

            return response()->view('errors.419', [], 419);
        });

        $messages = [
            400 => 'Permintaan tidak dapat diproses. Periksa kembali data yang dikirim.',
            401 => 'Silakan masuk ke akunmu untuk melanjutkan.',
            403 => 'Kamu tidak memiliki izin untuk mengakses halaman ini.',
            404 => 'Data atau halaman yang kamu cari tidak ditemukan.',
            419 => 'Sesi Anda telah berakhir. Silakan muat ulang halaman.',
            422 => 'Data yang dikirim belum sesuai. Periksa kembali isianmu.',
            429 => 'Terlalu banyak permintaan. Silakan tunggu sebentar lalu coba lagi.',
            500 => 'Maaf, permintaanmu belum dapat diproses. Silakan coba beberapa saat lagi.',
            503 => 'Layanan sedang tidak tersedia. Silakan coba kembali beberapa saat lagi.',
        ];

        $exceptions->render(function (\Throwable $e, $request) use ($messages) {
            if ($e instanceof \Illuminate\Auth\AuthenticationException) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => $messages[401]], 401);
                }

                return null;
            }

            if ($e instanceof \Illuminate\Auth\Access\AuthorizationException) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => $messages[403]], 403);
                }

                return response()->view('errors.page', [
                    'code' => 403,
                    'message' => $messages[403],
                ], 403);
            }

            if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => $messages[404]], 404);
                }

                return response()->view('errors.page', [
                    'code' => 404,
                    'message' => $messages[404],
                ], 404);
            }

            if (
                $e instanceof \Illuminate\Validation\ValidationException
                || $e instanceof \Illuminate\Session\TokenMismatchException
            ) {
                return null;
            }

            $status = $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                ? $e->getStatusCode()
                : 500;

            if (!isset($messages[$status])) {
                return null;
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => $messages[$status]], $status);
            }

            if ($status === 419) {
                return response()->view('errors.419', [], 419);
            }

            return response()->view('errors.page', [
                'code' => $status,
                'message' => $messages[$status],
            ], $status);
        });
    })->create();
