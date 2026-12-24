<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Untuk aksi yang dikirim live.js: redirect dikembalikan sebagai JSON, sehingga browser
 * tidak mengikutinya diam-diam dan pesan flash tetap tersimpan untuk halaman tujuan.
 */
class LiveNavigation
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->headers->get('X-Live') === '1' && $response instanceof RedirectResponse) {
            return response()->json(['redirect' => $response->getTargetUrl()]);
        }

        return $response;
    }
}
