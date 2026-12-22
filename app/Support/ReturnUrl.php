<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Return URL aman untuk konteks admin (filter, search, pagination, sorting, tab).
 * Hanya path relatif internal yang diizinkan: mencegah open redirect.
 */
class ReturnUrl
{
    /** Prefix path internal yang boleh menjadi tujuan kembali. */
    private const ALLOWED_PREFIXES = ['/admin'];

    /** Kembalikan path+query yang valid, atau null. */
    public static function sanitize(mixed $value, ?Request $request = null): ?string
    {
        if (! is_string($value) || $value === '' || strlen($value) > 2000) {
            return null;
        }

        // Boleh URL absolut hanya bila host sama dengan aplikasi; selebihnya ditolak.
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $value) || str_starts_with($value, '//')) {
            $parts = parse_url($value);
            $host = $parts['host'] ?? null;
            $current = ($request ?? request())->getHost();
            if (! $host || strcasecmp($host, $current) !== 0 || isset($parts['user']) || isset($parts['pass'])) {
                return null;
            }
            $value = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        }

        // Harus path absolut internal tanpa backslash / karakter kontrol / traversal.
        if (! str_starts_with($value, '/') || str_starts_with($value, '//')
            || str_contains($value, '\\') || preg_match('/[\x00-\x1F\x7F]/', $value)
            || str_contains($value, '/../') || str_ends_with(strtok($value, '?'), '/..')) {
            return null;
        }

        $path = strtok($value, '?');
        foreach (self::ALLOWED_PREFIXES as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return $value;
            }
        }

        return null;
    }

    /** Tujuan setelah aksi: return_to tervalidasi, selain itu fallback. */
    public static function resolve(Request $request, string $fallback): string
    {
        $safe = self::sanitize($request->input('return_to'), $request);

        return $safe ? url($safe) : $fallback;
    }

    /** Nilai hidden input untuk halaman yang sedang dirender (null bila tidak ada konteks). */
    public static function forForm(?Request $request = null): ?string
    {
        $request ??= request();

        if ($safe = self::sanitize(old('return_to') ?? $request->query('return_to'), $request)) {
            return $safe;
        }

        $current = '/' . ltrim($request->path(), '/');
        if ($request->isMethod('GET') && str_ends_with($current, '/') === false
            && ($request->route()?->getName() && str_ends_with($request->route()->getName(), '.index'))) {
            return self::sanitize($request->getRequestUri(), $request);
        }

        $previous = self::sanitize($request->headers->get('referer'), $request);
        if ($previous && strtok($previous, '?') !== $current) {
            return $previous;
        }

        return null;
    }

    /** Tautan ke detail/edit yang membawa konteks daftar (filter, pencarian, halaman). */
    public static function with(string $url): string
    {
        $context = self::forForm();

        return $context ? $url . (str_contains($url, '?') ? '&' : '?') . http_build_query(['return_to' => $context]) : $url;
    }

    /** Tujuan tombol "Kembali": konteks daftar yang sama bila ada, selain itu daftar polos. */
    public static function back(string $indexUrl): string
    {
        $context = self::forForm();
        $indexPath = parse_url($indexUrl, PHP_URL_PATH);

        return $context && $indexPath && str_ends_with($indexPath, (string) strtok($context, '?'))
            ? url($context)
            : $indexUrl;
    }
}
