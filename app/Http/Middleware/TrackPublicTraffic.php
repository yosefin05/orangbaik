<?php

namespace App\Http\Middleware;

use App\Models\AnalyticsEvent;
use App\Services\Analytics\AnalyticsRecorder;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * Mencatat page_view / campaign_view hanya untuk halaman HTML publik yang berhasil (200).
 * Dicatat setelah response dibuat, dengan satu INSERT; tidak ada query baca.
 */
class TrackPublicTraffic
{
    public function __construct(private readonly AnalyticsRecorder $recorder)
    {
    }

    public function handle(Request $request, Closure $next): BaseResponse
    {
        $response = $next($request);

        try {
            $this->track($request, $response);
        } catch (\Throwable $e) {
            // Analytics tidak boleh memengaruhi response.
        }

        return $response;
    }

    private function track(Request $request, BaseResponse $response): void
    {
        if (! $request->isMethod('GET') || $request->ajax() || $request->expectsJson()) {
            return;
        }
        if ($response->getStatusCode() !== 200 || $response instanceof JsonResponse) {
            return;
        }
        if (! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return;
        }
        if (in_array(strtolower((string) $request->headers->get('Purpose', $request->headers->get('Sec-Purpose'))), ['prefetch', 'prerender'], true)) {
            return;
        }

        $first = strtolower(explode('/', trim($request->path(), '/'))[0] ?? '');
        if (in_array($first, config('analytics.ignored_prefixes', []), true)) {
            return;
        }
        // Halaman instruksi/status pembayaran memuat token; jangan dicatat sebagai traffic.
        if ($request->routeIs('donasi.bayar.*', 'donasi.payment.*', 'donasi.status', 'donasi.resume', 'kwitansi.*', 'riwayat-donasi.*')) {
            return;
        }
        if ($this->recorder->shouldIgnore($request)) {
            return;
        }

        $identity = $this->recorder->identity($request);
        $base = $identity + [
            'path' => $this->recorder->cleanPath($request),
            'referrer_host' => $this->recorder->referrerHost($request),
        ];

        $this->recorder->record(AnalyticsEvent::PAGE_VIEW, $base);

        $original = $response instanceof Response ? $response->original : null;
        if ($original instanceof \Illuminate\View\View && $original->name() === 'pages.campaign.show') {
            $campaign = $original->getData()['campaign'] ?? null;
            if ($campaign && $campaign->getKey()) {
                $this->recorder->record(AnalyticsEvent::CAMPAIGN_VIEW, $base + ['campaign_id' => $campaign->getKey()]);
            }
        }
    }
}
