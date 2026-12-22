<?php

namespace App\Services\Analytics;

use App\Models\AnalyticsEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Satu-satunya pintu tulis analytics. Tidak pernah melempar exception ke pemanggil:
 * kegagalan analytics tidak boleh mengganggu donasi/pembayaran.
 */
class AnalyticsRecorder
{
    private const BOT_PATTERN = '/bot|crawl|spider|slurp|facebookexternalhit|whatsapp|preview|monitor|uptime|curl|wget|python-requests|headless|lighthouse|gtmetrix/i';

    public function enabled(): bool
    {
        return (bool) config('analytics.enabled');
    }

    /** True bila request berasal dari admin, bot, atau visitor yang mengaktifkan Do-Not-Track. */
    public function shouldIgnore(Request $request): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        $user = $request->user();
        if ($user && ($user->role ?? null) === 'admin') {
            return true;
        }

        if ($request->headers->get('DNT') === '1' || $request->headers->get('Sec-GPC') === '1') {
            return true;
        }

        $agent = (string) $request->userAgent();

        return $agent === '' || preg_match(self::BOT_PATTERN, $agent) === 1;
    }

    /**
     * Resolve visitor & session (pseudonim). Cookie baru di-queue bila belum ada.
     *
     * @return array{visitor_id: string, session_id: string}
     */
    public function identity(Request $request): array
    {
        if ($request->attributes->has('analytics.identity')) {
            return $request->attributes->get('analytics.identity');
        }

        $visitorRaw = (string) $request->cookie(config('analytics.visitor_cookie'));
        if (! preg_match('/^[a-f0-9]{32}$/', $visitorRaw)) {
            $visitorRaw = bin2hex(random_bytes(16));
        }
        // Queue ulang setiap kali agar masa berlaku bergeser, nilai tetap sama.
        Cookie::queue(Cookie::make(config('analytics.visitor_cookie'), $visitorRaw, config('analytics.visitor_cookie_days') * 1440, '/', null, $request->isSecure(), true, false, 'lax'));

        $sessionRaw = (string) $request->cookie(config('analytics.session_cookie'));
        if (! preg_match('/^[a-f0-9]{32}$/', $sessionRaw)) {
            $sessionRaw = bin2hex(random_bytes(16));
        }
        // Rolling: setiap aktivitas memperpanjang session sebesar session_minutes.
        Cookie::queue(Cookie::make(config('analytics.session_cookie'), $sessionRaw, (int) config('analytics.session_minutes'), '/', null, $request->isSecure(), true, false, 'lax'));

        $identity = [
            'visitor_id' => $this->pseudonym($visitorRaw),
            'session_id' => $this->pseudonym($sessionRaw),
        ];
        $request->attributes->set('analytics.identity', $identity);

        return $identity;
    }

    /** Identity dari cookie yang SUDAH ada saja (tanpa membuat/menulis cookie), untuk observer. */
    public function existingIdentity(?Request $request): array
    {
        $none = ['visitor_id' => null, 'session_id' => null];
        if (! $request) {
            return $none;
        }
        if ($request->attributes->has('analytics.identity')) {
            return $request->attributes->get('analytics.identity');
        }
        $v = (string) $request->cookie(config('analytics.visitor_cookie'));
        $s = (string) $request->cookie(config('analytics.session_cookie'));

        return [
            'visitor_id' => preg_match('/^[a-f0-9]{32}$/', $v) ? $this->pseudonym($v) : null,
            'session_id' => preg_match('/^[a-f0-9]{32}$/', $s) ? $this->pseudonym($s) : null,
        ];
    }

    public function pseudonym(string $raw): string
    {
        return hash_hmac('sha256', $raw, (string) config('app.key'));
    }

    /** Path tanpa query string / token, dipotong agar tidak menyimpan data sensitif. */
    public function cleanPath(Request $request): string
    {
        return Str::limit('/' . ltrim($request->path(), '/'), 190, '');
    }

    public function referrerHost(Request $request): ?string
    {
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
        if (! is_string($host) || $host === '' || strcasecmp($host, $request->getHost()) === 0) {
            return null;
        }

        return Str::limit(strtolower($host), 120, '');
    }

    /**
     * Catat event. Untuk event yang punya pembayaran_id, duplikat diabaikan oleh unique index.
     */
    public function record(string $type, array $attrs = []): bool
    {
        try {
            $now = now();
            $row = array_merge([
                'event_type' => $type,
                'visitor_id' => null,
                'session_id' => null,
                'campaign_id' => null,
                'pembayaran_id' => null,
                'path' => null,
                'referrer_host' => null,
                'occurred_at' => $now,
                'created_at' => $now,
            ], $attrs);

            return AnalyticsEvent::query()->insertOrIgnore([$row]) > 0;
        } catch (\Throwable $e) {
            Log::warning('analytics: gagal mencatat event', ['type' => $type, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
