<?php

namespace App\Services\Analytics;

use App\Models\AnalyticsEvent as E;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Seluruh angka dashboard dihitung di database (agregat). Tidak ada data dummy:
 * bila belum ada data, bagian terkait mengembalikan nilai kosong dan UI menampilkan empty state.
 *
 * Definisi:
 *  - Donasi berhasil  : pembayaran.transaction_status = 'settlement', tanggal = COALESCE(paid_at, updated_at).
 *  - Donatur unik     : mengikuti prioritas Donasi::donor_identity_key (user_id > email > no_hp > donasi).
 *  - Visitor unik     : COUNT DISTINCT visitor_id (pseudonim, per perangkat/browser).
 *  - Session          : COUNT DISTINCT session_id (jeda aktivitas > config analytics.session_minutes = session baru).
 *  - Conversion rate  : donasi berhasil / visitor unik yang melihat campaign (campaign_view) pada periode yang sama.
 */
class AnalyticsReport
{
    public const MIN_VIEWS_FOR_RATE = 20;

    private const SETTLED_AT = 'COALESCE(pembayaran.paid_at, pembayaran.updated_at)';

    public CarbonImmutable $start;
    public CarbonImmutable $end;
    public CarbonImmutable $prevStart;
    public CarbonImmutable $prevEnd;

    public function __construct(public readonly int $days = 30)
    {
        $this->end = CarbonImmutable::now();
        $this->start = $this->end->subDays($days - 1)->startOfDay();
        $this->prevEnd = $this->start->subSecond();
        $this->prevStart = $this->start->subDays($days);
    }

    public static function normalizeDays(mixed $value): int
    {
        return in_array((int) $value, [7, 30, 90, 365], true) ? (int) $value : 30;
    }

    public function build(): array
    {
        $donations = $this->donations();
        $traffic = $this->traffic();
        $funnel = $this->funnel();
        $campaigns = $this->campaigns($traffic);
        $donors = $this->donors();

        return [
            'days' => $this->days,
            'range' => ['start' => $this->start, 'end' => $this->end, 'prev_start' => $this->prevStart, 'prev_end' => $this->prevEnd],
            'tracking_since' => $this->trackingSince(),
            'donations' => $donations,
            'traffic' => $traffic,
            'funnel' => $funnel,
            'campaigns' => $campaigns,
            'donors' => $donors,
            'insights' => $this->insights($donations, $traffic, $campaigns, $donors),
        ];
    }

    public function trackingSince(): ?CarbonImmutable
    {
        $first = E::query()->min('occurred_at');

        return $first ? CarbonImmutable::parse($first) : null;
    }

    // ------------------------------------------------------------------ donations

    private function settledBase()
    {
        return DB::table('pembayaran')
            ->join('donasi', 'donasi.id', '=', 'pembayaran.donasi_id')
            ->where('pembayaran.transaction_status', 'settlement');
    }

    private function between($query, CarbonImmutable $from, CarbonImmutable $to)
    {
        return $query->whereRaw(self::SETTLED_AT . ' between ? and ?', [$from->toDateTimeString(), $to->toDateTimeString()]);
    }

    private function totals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = $this->between($this->settledBase(), $from, $to)
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(donasi.nominal),0) as amount')
            ->first();

        return ['count' => (int) $row->c, 'amount' => (int) $row->amount];
    }

    private function donations(): array
    {
        $cur = $this->totals($this->start, $this->end);
        $prev = $this->totals($this->prevStart, $this->prevEnd);

        $daily = $this->between($this->settledBase(), $this->start, $this->end)
            ->selectRaw('DATE(' . self::SETTLED_AT . ') as d, COUNT(*) as c, SUM(donasi.nominal) as amount')
            ->groupBy('d')->orderBy('d')->get()->keyBy('d');

        $series = [];
        for ($i = 0; $i < $this->days; $i++) {
            $day = $this->start->addDays($i)->toDateString();
            $series[] = [
                'date' => $day,
                'amount' => (int) ($daily[$day]->amount ?? 0),
                'count' => (int) ($daily[$day]->c ?? 0),
            ];
        }

        return [
            'current' => $cur,
            'previous' => $prev,
            'amount_growth' => $this->growth($cur['amount'], $prev['amount']),
            'count_growth' => $this->growth($cur['count'], $prev['count']),
            'avg' => $cur['count'] > 0 ? (int) round($cur['amount'] / $cur['count']) : null,
            'daily' => $series,
            'weekly' => $this->bucket($series, 'o-W', 'Mgg'),
            'monthly' => $this->bucket($series, 'Y-m', 'Bln'),
            'pending_now' => DB::table('pembayaran')->where('transaction_status', 'pending')->count(),
            'failed_period' => DB::table('pembayaran')->whereIn('transaction_status', ['failed', 'expired', 'expire'])
                ->whereBetween('updated_at', [$this->start->toDateTimeString(), $this->end->toDateTimeString()])->count(),
        ];
    }

    private function bucket(array $daily, string $format, string $unused): array
    {
        $out = [];
        foreach ($daily as $row) {
            $key = CarbonImmutable::parse($row['date'])->format($format);
            $out[$key] ??= ['label' => $row['date'], 'amount' => 0, 'count' => 0];
            $out[$key]['amount'] += $row['amount'];
            $out[$key]['count'] += $row['count'];
        }

        return array_values($out);
    }

    private function growth(int|float $current, int|float $previous): ?float
    {
        // Tanpa periode pembanding yang bermakna, pertumbuhan tidak dihitung (bukan 0%/100% palsu).
        return $previous > 0 ? round((($current - $previous) / $previous) * 100, 1) : null;
    }

    // ------------------------------------------------------------------ traffic

    private function eventCounts(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = E::query()
            ->whereBetween('occurred_at', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->selectRaw("event_type,
                COUNT(*) as events,
                COUNT(DISTINCT visitor_id) as visitors,
                COUNT(DISTINCT session_id) as sessions")
            ->groupBy('event_type')->get()->keyBy('event_type');

        return $rows->map(fn ($r) => ['events' => (int) $r->events, 'visitors' => (int) $r->visitors, 'sessions' => (int) $r->sessions])->all();
    }

    private function traffic(): array
    {
        $cur = $this->eventCounts($this->start, $this->end);
        $prev = $this->eventCounts($this->prevStart, $this->prevEnd);

        $pv = fn (array $c) => $c[E::PAGE_VIEW]['events'] ?? 0;

        $visitors = E::query()->where('event_type', E::PAGE_VIEW)
            ->whereBetween('occurred_at', [$this->start->toDateTimeString(), $this->end->toDateTimeString()])
            ->distinct()->count('visitor_id');
        $sessions = E::query()->where('event_type', E::PAGE_VIEW)
            ->whereBetween('occurred_at', [$this->start->toDateTimeString(), $this->end->toDateTimeString()])
            ->distinct()->count('session_id');
        $prevVisitors = E::query()->where('event_type', E::PAGE_VIEW)
            ->whereBetween('occurred_at', [$this->prevStart->toDateTimeString(), $this->prevEnd->toDateTimeString()])
            ->distinct()->count('visitor_id');

        $dailyRows = E::query()->where('event_type', E::PAGE_VIEW)
            ->whereBetween('occurred_at', [$this->start->toDateTimeString(), $this->end->toDateTimeString()])
            ->selectRaw('DATE(occurred_at) as d, COUNT(*) as views, COUNT(DISTINCT visitor_id) as visitors')
            ->groupBy('d')->get()->keyBy('d');

        $series = [];
        for ($i = 0; $i < $this->days; $i++) {
            $day = $this->start->addDays($i)->toDateString();
            $series[] = ['date' => $day, 'views' => (int) ($dailyRows[$day]->views ?? 0), 'visitors' => (int) ($dailyRows[$day]->visitors ?? 0)];
        }

        return [
            'page_views' => $pv($cur),
            'page_views_prev' => $pv($prev),
            'page_views_growth' => $this->growth($pv($cur), $pv($prev)),
            'unique_visitors' => $visitors,
            'unique_visitors_growth' => $this->growth($visitors, $prevVisitors),
            'sessions' => $sessions,
            'campaign_views' => $cur[E::CAMPAIGN_VIEW]['events'] ?? 0,
            'daily' => $series,
            'landing_pages' => $this->landingPages(),
            'has_data' => ($cur[E::PAGE_VIEW]['events'] ?? 0) > 0,
        ];
    }

    private function landingPages(): Collection
    {
        $first = E::query()->where('event_type', E::PAGE_VIEW)
            ->whereBetween('occurred_at', [$this->start->toDateTimeString(), $this->end->toDateTimeString()])
            ->whereNotNull('session_id')
            ->selectRaw('MIN(id) as id')->groupBy('session_id');

        return DB::table('analytics_events as e')
            ->joinSub($first, 'f', 'f.id', '=', 'e.id')
            ->selectRaw('e.path, COUNT(*) as sessions')
            ->groupBy('e.path')->orderByDesc('sessions')->limit(5)->get();
    }

    // ------------------------------------------------------------------ funnel

    private function funnel(): array
    {
        $from = $this->start->toDateTimeString();
        $to = $this->end->toDateTimeString();

        $distinctSessions = fn (string $type) => E::query()->where('event_type', $type)
            ->whereBetween('occurred_at', [$from, $to])->distinct()->count('session_id');
        $events = fn (string $type) => E::query()->where('event_type', $type)
            ->whereBetween('occurred_at', [$from, $to])->count();

        $stages = [
            ['key' => 'views', 'label' => 'Campaign dilihat', 'value' => $distinctSessions(E::CAMPAIGN_VIEW), 'unit' => 'session'],
            ['key' => 'clicks', 'label' => 'Klik tombol donasi', 'value' => $distinctSessions(E::DONATE_BUTTON_CLICK), 'unit' => 'session'],
            ['key' => 'checkout', 'label' => 'Checkout dimulai', 'value' => $events(E::CHECKOUT_STARTED), 'unit' => 'transaksi'],
            ['key' => 'confirmed', 'label' => 'Donasi terkonfirmasi', 'value' => $events(E::DONATION_CONFIRMED), 'unit' => 'transaksi'],
        ];

        // Rasio antar-tahap hanya antara tahap bersatuan sama (session↔session, transaksi↔transaksi);
        // klik(session) → checkout(transaksi) tidak dibagi karena satuannya berbeda.
        foreach ($stages as $i => &$s) {
            $prev = $stages[$i - 1] ?? null;
            $s['step_rate'] = ($prev && $prev['unit'] === $s['unit'] && $prev['value'] > 0)
                ? round(min($s['value'], $prev['value']) / $prev['value'] * 100, 1) : null;
        }
        unset($s);

        return [
            'stages' => $stages,
            // Bukti transfer hanya relevan untuk transfer manual; ditampilkan terpisah agar tidak merusak rasio gateway.
            'proof_submitted' => $events(E::PROOF_SUBMITTED),
            'has_data' => collect($stages)->sum('value') > 0,
        ];
    }

    // ------------------------------------------------------------------ donors

    private function donorCounts(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = $this->between($this->settledBase(), $from, $to)->selectRaw("
            COUNT(DISTINCT CASE WHEN donasi.user_id IS NOT NULL THEN donasi.user_id END) as by_user,
            COUNT(DISTINCT CASE WHEN donasi.user_id IS NULL AND TRIM(COALESCE(donasi.email,'')) <> '' THEN LOWER(TRIM(donasi.email)) END) as by_email,
            COUNT(DISTINCT CASE WHEN donasi.user_id IS NULL AND TRIM(COALESCE(donasi.email,'')) = '' AND TRIM(COALESCE(donasi.no_hp,'')) <> '' THEN TRIM(donasi.no_hp) END) as by_phone,
            SUM(CASE WHEN donasi.user_id IS NULL AND TRIM(COALESCE(donasi.email,'')) = '' AND TRIM(COALESCE(donasi.no_hp,'')) = '' THEN 1 ELSE 0 END) as anonymous_rows
        ")->first();

        return [
            'unique' => (int) $row->by_user + (int) $row->by_email + (int) $row->by_phone + (int) $row->anonymous_rows,
        ];
    }

    private function repeatDonors(): int
    {
        $base = fn () => $this->between($this->settledBase(), $this->start, $this->end);

        $byUser = $base()->whereNotNull('donasi.user_id')->groupBy('donasi.user_id')->havingRaw('COUNT(*) > 1')->selectRaw('1')->get()->count();
        $byEmail = $base()->whereNull('donasi.user_id')->whereRaw("TRIM(COALESCE(donasi.email,'')) <> ''")
            ->groupByRaw('LOWER(TRIM(donasi.email))')->havingRaw('COUNT(*) > 1')->selectRaw('1')->get()->count();
        $byPhone = $base()->whereNull('donasi.user_id')->whereRaw("TRIM(COALESCE(donasi.email,'')) = ''")->whereRaw("TRIM(COALESCE(donasi.no_hp,'')) <> ''")
            ->groupByRaw('TRIM(donasi.no_hp)')->havingRaw('COUNT(*) > 1')->selectRaw('1')->get()->count();

        return $byUser + $byEmail + $byPhone;
    }

    private function donors(): array
    {
        $cur = $this->donorCounts($this->start, $this->end)['unique'];
        $prev = $this->donorCounts($this->prevStart, $this->prevEnd)['unique'];
        $count = $this->totals($this->start, $this->end);

        return [
            'unique' => $cur,
            'previous' => $prev,
            'growth' => $this->growth($cur, $prev),
            'repeat' => $this->repeatDonors(),
            'frequency' => $cur > 0 ? round($count['count'] / $cur, 2) : null,
            'average_donation' => $count['count'] > 0 ? (int) round($count['amount'] / $count['count']) : null,
        ];
    }

    // ------------------------------------------------------------------ campaigns

    private function campaigns(array $traffic): array
    {
        $rows = $this->between($this->settledBase(), $this->start, $this->end)
            ->join('campaign', 'campaign.id', '=', 'donasi.campaign_id')
            ->selectRaw("campaign.id, campaign.judul,
                COUNT(*) as donations,
                SUM(donasi.nominal) as amount,
                COUNT(DISTINCT CASE WHEN donasi.user_id IS NOT NULL THEN donasi.user_id END)
                 + COUNT(DISTINCT CASE WHEN donasi.user_id IS NULL AND TRIM(COALESCE(donasi.email,'')) <> '' THEN LOWER(TRIM(donasi.email)) END)
                 + COUNT(DISTINCT CASE WHEN donasi.user_id IS NULL AND TRIM(COALESCE(donasi.email,'')) = '' AND TRIM(COALESCE(donasi.no_hp,'')) <> '' THEN TRIM(donasi.no_hp) END)
                 + SUM(CASE WHEN donasi.user_id IS NULL AND TRIM(COALESCE(donasi.email,'')) = '' AND TRIM(COALESCE(donasi.no_hp,'')) = '' THEN 1 ELSE 0 END) as donors")
            ->groupBy('campaign.id', 'campaign.judul')->get()->keyBy('id');

        $prevAmounts = $this->between($this->settledBase(), $this->prevStart, $this->prevEnd)
            ->selectRaw('donasi.campaign_id as id, SUM(donasi.nominal) as amount')->groupBy('donasi.campaign_id')->pluck('amount', 'id');

        $views = E::query()->where('event_type', E::CAMPAIGN_VIEW)->whereNotNull('campaign_id')
            ->whereBetween('occurred_at', [$this->start->toDateTimeString(), $this->end->toDateTimeString()])
            ->selectRaw('campaign_id, COUNT(*) as views, COUNT(DISTINCT visitor_id) as visitors')
            ->groupBy('campaign_id')->get()->keyBy('campaign_id');

        $titles = DB::table('campaign')->whereIn('id', $views->keys()->merge($rows->keys())->merge($prevAmounts->keys())->unique())->pluck('judul', 'id');

        $all = collect($titles)->map(function ($title, $id) use ($rows, $views, $prevAmounts) {
            $visitors = (int) ($views[$id]->visitors ?? 0);
            $donations = (int) ($rows[$id]->donations ?? 0);

            return [
                'id' => (int) $id,
                'title' => $title,
                'amount' => (int) ($rows[$id]->amount ?? 0),
                'prev_amount' => (int) ($prevAmounts[$id] ?? 0),
                'donations' => $donations,
                'donors' => (int) ($rows[$id]->donors ?? 0),
                'views' => (int) ($views[$id]->views ?? 0),
                'visitors' => $visitors,
                'conversion' => $visitors >= self::MIN_VIEWS_FOR_RATE ? round(min($donations, $visitors) / $visitors * 100, 2) : null,
            ];
        })->values();

        return [
            'top_amount' => $all->where('amount', '>', 0)->sortByDesc('amount')->take(5)->values(),
            'top_donors' => $all->where('donors', '>', 0)->sortByDesc('donors')->take(5)->values(),
            'top_visits' => $all->where('visitors', '>', 0)->sortByDesc('visitors')->take(5)->values(),
            'top_conversion' => $all->whereNotNull('conversion')->where('conversion', '>', 0)->sortByDesc('conversion')->take(5)->values(),
            'declining' => $all->filter(fn ($c) => $c['prev_amount'] > 0 && $c['amount'] < $c['prev_amount'])
                ->map(fn ($c) => $c + ['change' => round((($c['amount'] - $c['prev_amount']) / $c['prev_amount']) * 100, 1)])
                ->sortBy('change')->take(5)->values(),
        ];
    }

    // ------------------------------------------------------------------ insights

    private function insights(array $donations, array $traffic, array $campaigns, array $donors): array
    {
        $out = [];

        if ($donations['amount_growth'] !== null) {
            $g = $donations['amount_growth'];
            $out[] = [
                'tone' => $g >= 0 ? 'positive' : 'warning',
                'text' => sprintf('Dana terkumpul %s %s%% dibanding %d hari sebelumnya.', $g >= 0 ? 'naik' : 'turun', abs($g), $this->days),
            ];
        }

        if ($campaigns['top_amount']->isNotEmpty() && $donations['current']['amount'] > 0) {
            $top = $campaigns['top_amount']->first();
            $share = round($top['amount'] / $donations['current']['amount'] * 100);
            $out[] = ['tone' => 'info', 'text' => sprintf('"%s" menyumbang %d%% dari dana terkumpul pada periode ini.', $top['title'], $share)];
        }

        if ($campaigns['top_conversion']->isNotEmpty()) {
            $c = $campaigns['top_conversion']->first();
            $out[] = ['tone' => 'info', 'text' => sprintf('Conversion tertinggi: "%s" (%s%% dari %d visitor).', $c['title'], rtrim(rtrim(number_format($c['conversion'], 2, ',', '.'), '0'), ','), $c['visitors'])];
        }

        if ($campaigns['declining']->isNotEmpty()) {
            $d = $campaigns['declining']->first();
            $out[] = ['tone' => 'warning', 'text' => sprintf('Dana "%s" turun %s%% dibanding periode sebelumnya.', $d['title'], abs($d['change']))];
        }

        if ($donors['unique'] > 0 && $donors['repeat'] > 0) {
            $out[] = ['tone' => 'positive', 'text' => sprintf('%d dari %d donatur berdonasi lebih dari sekali pada periode ini.', $donors['repeat'], $donors['unique'])];
        }

        return $out;
    }
}
