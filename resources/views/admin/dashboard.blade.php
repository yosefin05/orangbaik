@extends('layouts.admin')

@section('page-title', 'Dashboard')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/admin/dashboard-analytics.css') }}?v={{ filemtime(public_path('css/admin/dashboard-analytics.css')) }}">
@endpush

@php
    use App\Support\SvgChart;
    use App\Services\Analytics\AnalyticsReport;

    $a = $analytics;
    $rp = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.');
    $num = fn ($n) => number_format((int) $n, 0, ',', '.');
    $dt = fn ($d) => $d?->locale('id')->translatedFormat('j M Y');
    $don = $a['donations'];
    $tr = $a['traffic'];
    $fn = $a['funnel'];
    $dr = $a['donors'];
    $cp = $a['campaigns'];
    $since = $a['tracking_since'];

    // Conversion rate: donasi berhasil / visitor unik yang melihat campaign pada periode yang sama.
    $campaignVisitors = collect($cp['top_visits'])->sum('visitors'); // fallback tidak dipakai bila query penuh tersedia
    $viewSessions = collect($fn['stages'])->firstWhere('key', 'views')['value'] ?? 0;
    $conversion = $viewSessions >= AnalyticsReport::MIN_VIEWS_FOR_RATE
        ? round(min($don['current']['count'], $viewSessions) / $viewSessions * 100, 2) : null;

    $delta = function ($g) {
        if ($g === null) return '<span class="dx-delta is-na" title="Belum ada periode pembanding">—</span>';
        $cls = $g > 0 ? 'is-up' : ($g < 0 ? 'is-down' : 'is-flat');
        $icon = $g > 0 ? 'bi-arrow-up-right' : ($g < 0 ? 'bi-arrow-down-right' : 'bi-dash');
        return '<span class="dx-delta ' . $cls . '"><i class="bi ' . $icon . '"></i>' . number_format(abs($g), 1, ',', '.') . '%</span>';
    };
    $ranges = [7 => '7 hari', 30 => '30 hari', 90 => '90 hari', 365 => '1 tahun'];
@endphp

@section('content')

    {{-- ================= SAPAAN ADMIN ================= --}}
    <section class="dx-welcome">
        <div>
            <h2>Selamat datang, {{ auth()->user()->name }}</h2>
            <p>Berikut ringkasan aktivitas platform OrangBaik.id.</p>
        </div>
        <nav class="dx-welcome-actions" aria-label="Aksi cepat">
            <a href="{{ route('admin.campaign.index') }}"><i class="bi bi-megaphone" aria-hidden="true"></i> Kelola campaign</a>
            <a href="{{ route('admin.donasi.index') }}"><i class="bi bi-wallet2" aria-hidden="true"></i> Lihat donasi</a>
        </nav>
    </section>

    {{-- ================= HEADER + PERIODE ================= --}}
    <section class="dx-head">
        <div>
            <h2>Ringkasan Fundraising</h2>
            <p>
                {{ $dt($a['range']['start']) }} – {{ $dt($a['range']['end']) }}
                · dibanding {{ $a['days'] }} hari sebelumnya
            </p>
        </div>
        <nav class="dx-range" aria-label="Periode analytics">
            @foreach ($ranges as $d => $label)
                <a href="{{ route('admin.dashboard', ['range' => $d]) }}"
                   class="{{ $a['days'] === $d ? 'is-active' : '' }}"
                   @if($a['days'] === $d) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </section>

    @if ($since)
        <div class="dx-note"><i class="bi bi-info-circle"></i>
            Tracking aktif sejak {{ $dt($since) }}. Data traffic sebelum tanggal ini tidak tersedia dan tidak diperkirakan.
        </div>
    @else
        <div class="dx-note is-warn"><i class="bi bi-hourglass-split"></i>
            Tracking aktif, namun belum ada kunjungan publik tercatat. Angka traffic dan funnel akan muncul setelah ada pengunjung.
            Angka donasi di bawah dihitung dari data transaksi yang sudah ada.
        </div>
    @endif

    {{-- ================= PERLU TINDAKAN (sumber sama dengan badge sidebar: AdminNotificationComposer) ================= --}}
    @php
        $todo = [
            ['label' => 'Penggalang dana menunggu verifikasi', 'n' => $adminNavBadges['penggalang'] ?? 0, 'route' => route('admin.penggalang_dana.index'), 'icon' => 'bi-person-check'],
            ['label' => 'Campaign menunggu persetujuan', 'n' => $adminNavBadges['campaign'] ?? 0, 'route' => route('admin.campaign.index'), 'icon' => 'bi-megaphone'],
            ['label' => 'Bukti transfer menunggu verifikasi', 'n' => $adminNavBadges['donasi'] ?? 0, 'route' => route('admin.donasi.index'), 'icon' => 'bi-receipt'],
        ];
        $todoTotal = collect($todo)->sum('n');
    @endphp
    <section class="dx-card dx-todo" aria-labelledby="dx-todo-h">
        <header class="dx-card-h"><h3 id="dx-todo-h"><i class="bi bi-bell"></i> Perlu tindakan Anda</h3></header>
        @if ($todoTotal > 0)
            <ul class="dx-todo-list">
                @foreach ($todo as $t)
                    @if ($t['n'] > 0)
                        <li><a href="{{ $t['route'] }}"><i class="bi {{ $t['icon'] }}"></i><span>{{ $t['label'] }}</span><b>{{ $num($t['n']) }}</b><i class="bi bi-chevron-right"></i></a></li>
                    @endif
                @endforeach
            </ul>
        @else
            <p class="dx-empty"><i class="bi bi-check2-circle"></i> Semua beres — tidak ada antrean verifikasi.</p>
        @endif
    </section>

    {{-- ================= KPI ================= --}}
    <section class="dx-kpis" aria-label="Indikator utama">
        <article class="dx-kpi is-primary">
            <p class="dx-kpi-label">Dana berhasil terkumpul</p>
            <p class="dx-kpi-value">{{ $rp($don['current']['amount']) }}</p>
            <p class="dx-kpi-foot">{!! $delta($don['amount_growth']) !!} <span>periode ini · total sepanjang waktu {{ $rp($totalSettlementAmount) }}</span></p>
        </article>
        <article class="dx-kpi">
            <p class="dx-kpi-label">Transaksi settlement</p>
            <p class="dx-kpi-value">{{ $num($don['current']['count']) }}</p>
            <p class="dx-kpi-foot">{!! $delta($don['count_growth']) !!} <span>total {{ $num($settlementTransaksi) }}</span></p>
        </article>
        <article class="dx-kpi">
            <p class="dx-kpi-label">Donatur unik</p>
            <p class="dx-kpi-value">{{ $num($dr['unique']) }}</p>
            <p class="dx-kpi-foot">{!! $delta($dr['growth']) !!} <span>donasi berhasil</span></p>
        </article>
        <article class="dx-kpi">
            <p class="dx-kpi-label">Unique visitors</p>
            <p class="dx-kpi-value">{{ $tr['has_data'] ? $num($tr['unique_visitors']) : '—' }}</p>
            <p class="dx-kpi-foot">{!! $delta($tr['unique_visitors_growth']) !!} <span>pseudonim per browser</span></p>
        </article>
        <article class="dx-kpi">
            <p class="dx-kpi-label">Page views</p>
            <p class="dx-kpi-value">{{ $tr['has_data'] ? $num($tr['page_views']) : '—' }}</p>
            <p class="dx-kpi-foot">{!! $delta($tr['page_views_growth']) !!} <span>halaman publik</span></p>
        </article>
        <article class="dx-kpi">
            <p class="dx-kpi-label">Sessions</p>
            <p class="dx-kpi-value">{{ $tr['has_data'] ? $num($tr['sessions']) : '—' }}</p>
            <p class="dx-kpi-foot"><span>jeda &gt; 30 menit = session baru</span></p>
        </article>
        <article class="dx-kpi">
            <p class="dx-kpi-label">Campaign aktif</p>
            <p class="dx-kpi-value">{{ $num($activeCampaigns) }}</p>
            <p class="dx-kpi-foot"><span>dari {{ $num($totalCampaign) }} campaign</span></p>
        </article>
        <article class="dx-kpi">
            <p class="dx-kpi-label">Pending</p>
            <p class="dx-kpi-value">{{ $num($pendingTransaksi) }}</p>
            <p class="dx-kpi-foot"><a href="{{ route('admin.donasi.index') }}">Tinjau donasi <i class="bi bi-arrow-right"></i></a></p>
        </article>
        <article class="dx-kpi">
            <p class="dx-kpi-label">Gagal / expired</p>
            <p class="dx-kpi-value">{{ $num($failedTransaksi) }}</p>
            <p class="dx-kpi-foot"><span>tingkat sukses final {{ rtrim(rtrim(number_format($paymentSuccessRate, 1, ',', '.'), '0'), ',') }}%</span></p>
        </article>
        <article class="dx-kpi">
            <p class="dx-kpi-label">Conversion donasi</p>
            <p class="dx-kpi-value">{{ $conversion !== null ? rtrim(rtrim(number_format($conversion, 2, ',', '.'), '0'), ',') . '%' : '—' }}</p>
            <p class="dx-kpi-foot"><span>
                @if ($conversion !== null)
                    {{ $num($don['current']['count']) }} donasi ÷ {{ $num($viewSessions) }} session yang melihat campaign
                @else
                    Belum cukup data (min. {{ AnalyticsReport::MIN_VIEWS_FOR_RATE }} session melihat campaign)
                @endif
            </span></p>
        </article>
    </section>

    {{-- ================= USER TERBARU (tepat di bawah ringkasan) ================= --}}
    <section class="dx-card dx-users" aria-labelledby="dxUsersTitle">
        <div class="dx-users-head">
            <h3 id="dxUsersTitle"><i class="bi bi-people" aria-hidden="true"></i> User terbaru</h3>
            <a href="{{ route('admin.users.index') }}">Semua user <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </div>
        <div class="table-wrapper">
            <table class="data-table">
                <thead><tr><th>Nama</th><th>Email</th><th>Role</th><th>Verifikasi</th><th>Terdaftar</th><th class="text-center">Aksi</th></tr></thead>
                <tbody>
                    @forelse ($latestUsers as $u)
                        <tr>
                            <td><p class="cell-title">{{ $u->name }}</p></td>
                            <td>{{ $u->email }}</td>
                            <td><span class="badge {{ $u->role === 'admin' ? 'badge-red' : 'badge-blue' }}">{{ ucfirst($u->role) }}</span></td>
                            <td><span class="badge {{ $u->email_verified_at ? 'badge-green' : 'badge-red' }}">{{ $u->email_verified_at ? 'Terverifikasi' : 'Belum' }}</span></td>
                            <td>{{ $dt($u->created_at) ?? '-' }}</td>
                            <td class="text-center">
                                <a href="{{ route('admin.users.edit', $u->id) }}" class="action-link link-blue"><i class="bi bi-pencil-square" aria-hidden="true"></i> Edit</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-state">Belum ada user.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- ================= INSIGHTS ================= --}}
    <section class="dx-card" aria-labelledby="dx-insight-h">
        <header class="dx-card-h"><h3 id="dx-insight-h"><i class="bi bi-lightbulb"></i> Insight periode ini</h3></header>
        @if (count($a['insights']))
            <ul class="dx-insights">
                @foreach ($a['insights'] as $ins)
                    <li class="is-{{ $ins['tone'] }}">{{ $ins['text'] }}</li>
                @endforeach
            </ul>
            <p class="dx-muted dx-small">Insight bersifat deskriptif dari data periode terpilih; bukan klaim sebab-akibat.</p>
        @else
            <p class="dx-empty">Insight belum tersedia — data belum cukup pada periode ini.</p>
        @endif
    </section>

    {{-- ================= DONATION PERFORMANCE ================= --}}
    <section class="dx-card" aria-labelledby="dx-don-h">
        <header class="dx-card-h">
            <h3 id="dx-don-h"><i class="bi bi-cash-stack"></i> Performa donasi</h3>
            <div class="dx-tabs" role="tablist" aria-label="Granularitas">
                <button type="button" role="tab" class="is-active" data-dx-tab="daily" aria-selected="true">Harian</button>
                <button type="button" role="tab" data-dx-tab="weekly" aria-selected="false">Mingguan</button>
                <button type="button" role="tab" data-dx-tab="monthly" aria-selected="false">Bulanan</button>
            </div>
        </header>

        @if ($don['current']['count'] > 0)
            @foreach (['daily', 'weekly', 'monthly'] as $g)
                @php
                    $pts = collect($don[$g])->map(fn ($r) => [
                        'label' => ($g === 'daily' ? \Carbon\Carbon::parse($r['date'])->format('j M') : \Carbon\Carbon::parse($r['label'])->format('j M'))
                            . ': ' . $rp($r['amount']) . ' (' . $r['count'] . ' transaksi)',
                        'label_short' => $g === 'daily' ? \Carbon\Carbon::parse($r['date'])->format('j M') : \Carbon\Carbon::parse($r['label'])->format('j M'),
                        'value' => $r['amount'],
                    ])->all();
                @endphp
                <div class="dx-tabpanel" data-dx-panel="{{ $g }}" @if($g !== 'daily') hidden @endif>
                    {!! SvgChart::area($pts, 'Dana terkumpul ' . ['daily' => 'per hari', 'weekly' => 'per minggu', 'monthly' => 'per bulan'][$g]) !!}
                </div>
            @endforeach
            <dl class="dx-stats">
                <div><dt>Periode ini</dt><dd>{{ $rp($don['current']['amount']) }}</dd></div>
                <div><dt>Periode sebelumnya</dt><dd>{{ $rp($don['previous']['amount']) }}</dd></div>
                <div><dt>Pertumbuhan nominal</dt><dd>{!! $delta($don['amount_growth']) !!}</dd></div>
                <div><dt>Pertumbuhan transaksi</dt><dd>{!! $delta($don['count_growth']) !!}</dd></div>
                <div><dt>Rata-rata donasi</dt><dd>{{ $don['avg'] !== null ? $rp($don['avg']) : '—' }}</dd></div>
            </dl>
        @else
            <p class="dx-empty">Belum ada donasi berhasil pada periode ini.</p>
        @endif
    </section>

    <div class="dx-grid-2">
        {{-- ================= TRAFFIC ================= --}}
        <section class="dx-card" aria-labelledby="dx-traffic-h">
            <header class="dx-card-h"><h3 id="dx-traffic-h"><i class="bi bi-graph-up"></i> Traffic</h3></header>
            @if ($tr['has_data'])
                @php
                    $tp = collect($tr['daily'])->map(fn ($r) => [
                        'label' => \Carbon\Carbon::parse($r['date'])->format('j M') . ': ' . $r['visitors'] . ' visitor, ' . $r['views'] . ' views',
                        'label_short' => \Carbon\Carbon::parse($r['date'])->format('j M'),
                        'value' => $r['views'],
                    ])->all();
                @endphp
                {!! SvgChart::bars($tp, 'Page views harian') !!}
                <dl class="dx-stats">
                    <div><dt>Page views</dt><dd>{{ $num($tr['page_views']) }}</dd></div>
                    <div><dt>Unique visitors</dt><dd>{{ $num($tr['unique_visitors']) }}</dd></div>
                    <div><dt>Sessions</dt><dd>{{ $num($tr['sessions']) }}</dd></div>
                    <div><dt>Campaign views</dt><dd>{{ $num($tr['campaign_views']) }}</dd></div>
                </dl>
                <h4 class="dx-sub">Landing page teratas (halaman pertama per session)</h4>
                @if ($tr['landing_pages']->isNotEmpty())
                    <ol class="dx-rank">
                        @foreach ($tr['landing_pages'] as $lp)
                            <li><span class="dx-rank-name" title="{{ $lp->path }}">{{ $lp->path }}</span><b>{{ $num($lp->sessions) }}</b></li>
                        @endforeach
                    </ol>
                @endif
            @else
                <p class="dx-empty">Belum ada traffic publik tercatat pada periode ini.</p>
            @endif
        </section>

        {{-- ================= FUNNEL ================= --}}
        <section class="dx-card" aria-labelledby="dx-funnel-h">
            <header class="dx-card-h"><h3 id="dx-funnel-h"><i class="bi bi-funnel"></i> Funnel donasi</h3></header>
            @if ($fn['has_data'])
                @php $top = max(1, collect($fn['stages'])->max('value')); @endphp
                <ol class="dx-funnel">
                    @foreach ($fn['stages'] as $st)
                        <li>
                            <div class="dx-funnel-row">
                                <span>{{ $st['label'] }} <small>({{ $st['unit'] }})</small></span>
                                <b>{{ $num($st['value']) }}</b>
                            </div>
                            <div class="dx-funnel-bar"><i style="width: {{ min(100, round($st['value'] / $top * 100, 1)) }}%"></i></div>
                            @if ($st['step_rate'] !== null)
                                <small class="dx-muted">{{ number_format($st['step_rate'], 1, ',', '.') }}% dari tahap sebelumnya</small>
                            @endif
                        </li>
                    @endforeach
                </ol>
                <p class="dx-small dx-muted">
                    Bukti transfer diunggah (khusus transfer manual): <b>{{ $num($fn['proof_submitted']) }}</b>.
                    Rasio hanya dihitung antar tahap bersatuan sama; klik tombol dihitung per session dan tidak dicampur dengan checkout atau settlement.
                    Conversion = donasi terkonfirmasi ÷ session yang melihat campaign.
                </p>
            @else
                <p class="dx-empty">Funnel belum tersedia — belum ada event pada periode ini.</p>
            @endif
        </section>
    </div>

    {{-- ================= CAMPAIGN PERFORMANCE ================= --}}
    <section class="dx-card" aria-labelledby="dx-camp-h">
        <header class="dx-card-h"><h3 id="dx-camp-h"><i class="bi bi-megaphone"></i> Performa campaign</h3></header>
        <div class="dx-grid-3">
            <div>
                <h4 class="dx-sub">Dana terkumpul tertinggi</h4>
                @forelse ($cp['top_amount'] as $c)
                    <p class="dx-line"><a href="{{ route('admin.campaign.show', $c['id']) }}">{{ $c['title'] }}</a><b>{{ $rp($c['amount']) }}</b></p>
                @empty <p class="dx-empty-sm">Belum ada data.</p> @endforelse
            </div>
            <div>
                <h4 class="dx-sub">Donatur terbanyak</h4>
                @forelse ($cp['top_donors'] as $c)
                    <p class="dx-line"><a href="{{ route('admin.campaign.show', $c['id']) }}">{{ $c['title'] }}</a><b>{{ $num($c['donors']) }}</b></p>
                @empty <p class="dx-empty-sm">Belum ada data.</p> @endforelse
            </div>
            <div>
                <h4 class="dx-sub">Kunjungan tertinggi (visitor unik)</h4>
                @forelse ($cp['top_visits'] as $c)
                    <p class="dx-line"><a href="{{ route('admin.campaign.show', $c['id']) }}">{{ $c['title'] }}</a><b>{{ $num($c['visitors']) }}</b></p>
                @empty <p class="dx-empty-sm">Belum ada data tracking.</p> @endforelse
            </div>
            <div>
                <h4 class="dx-sub">Conversion terbaik <small>(min. {{ AnalyticsReport::MIN_VIEWS_FOR_RATE }} visitor)</small></h4>
                @forelse ($cp['top_conversion'] as $c)
                    <p class="dx-line"><a href="{{ route('admin.campaign.show', $c['id']) }}">{{ $c['title'] }}</a><b>{{ rtrim(rtrim(number_format($c['conversion'], 2, ',', '.'), '0'), ',') }}%</b></p>
                @empty <p class="dx-empty-sm">Belum cukup data.</p> @endforelse
            </div>
            <div class="dx-span-2">
                <h4 class="dx-sub">Perlu perhatian: dana turun dibanding periode sebelumnya</h4>
                @forelse ($cp['declining'] as $c)
                    <p class="dx-line"><a href="{{ route('admin.campaign.show', $c['id']) }}">{{ $c['title'] }}</a>
                        <b class="dx-neg">{{ number_format($c['change'], 1, ',', '.') }}%</b></p>
                @empty <p class="dx-empty-sm">Tidak ada campaign yang menurun, atau belum ada periode pembanding.</p> @endforelse
            </div>
        </div>
    </section>

    {{-- ================= DONOR ANALYTICS ================= --}}
    <section class="dx-card" aria-labelledby="dx-donor-h">
        <header class="dx-card-h"><h3 id="dx-donor-h"><i class="bi bi-people"></i> Analitik donatur</h3></header>
        <dl class="dx-stats">
            <div><dt>Donatur unik</dt><dd>{{ $num($dr['unique']) }}</dd></div>
            <div><dt>Pertumbuhan</dt><dd>{!! $delta($dr['growth']) !!}</dd></div>
            <div><dt>Donatur berulang</dt><dd>{{ $num($dr['repeat']) }}</dd></div>
            <div><dt>Frekuensi donasi / donatur</dt><dd>{{ $dr['frequency'] !== null ? number_format($dr['frequency'], 2, ',', '.') : '—' }}</dd></div>
            <div><dt>Rata-rata donasi</dt><dd>{{ $dr['average_donation'] !== null ? $rp($dr['average_donation']) : '—' }}</dd></div>
        </dl>
        <p class="dx-small dx-muted">
            Donatur dihitung dari identitas donasi (akun &gt; email &gt; no. HP) tanpa menampilkan nama atau kontak.
            Donatur berulang = berdonasi berhasil ≥ 2 kali dalam periode terpilih.
        </p>
    </section>

    {{-- ================= AKTIVITAS TERBARU ================= --}}
    <section class="dx-card" aria-labelledby="dx-act-h">
        <header class="dx-card-h">
            <h3 id="dx-act-h"><i class="bi bi-clock-history"></i> Aktivitas transaksi terbaru</h3>
            <a class="dx-link" href="{{ route('admin.donasi.index') }}">Semua donasi <i class="bi bi-arrow-right"></i></a>
        </header>
        @forelse ($recentPayments as $p)
            @php
                $st = $p->transaction_status;
                $cls = $st === 'settlement' ? 'is-ok' : ($st === 'pending' ? 'is-wait' : 'is-bad');
                $lbl = ['settlement' => 'Berhasil', 'pending' => 'Pending', 'expired' => 'Expired', 'expire' => 'Expired', 'failed' => 'Gagal'][$st] ?? ucfirst((string) $st);
            @endphp
            <p class="dx-act">
                <span class="dx-pill {{ $cls }}">{{ $lbl }}</span>
                <a href="{{ $p->donasi ? route('admin.donasi.show', $p->donasi->id) : route('admin.donasi.index') }}" class="dx-act-main">
                    {{ $p->donasi?->campaign?->judul ?? 'Campaign tidak ditemukan' }}
                </a>
                <b>{{ $rp($p->donasi?->nominal ?? 0) }}</b>
                <time datetime="{{ $p->updated_at }}">{{ $p->updated_at?->locale('id')->diffForHumans() }}</time>
            </p>
        @empty
            <p class="dx-empty">Belum ada transaksi.</p>
        @endforelse
    </section>

    {{-- ================= PLATFORM & AKSES CEPAT ================= --}}
    <section class="dx-card" aria-labelledby="dx-plat-h">
        <header class="dx-card-h"><h3 id="dx-plat-h"><i class="bi bi-grid"></i> Platform</h3></header>
        <dl class="dx-stats">
            <div><dt>Penggalang dana</dt><dd>{{ $num($totalPenggalangDana) }}</dd></div>
            <div><dt>Fundraiser aktif</dt><dd>{{ $num($totalFundraiser) }}</dd></div>
            <div><dt>User</dt><dd>{{ $num($totalUser) }}</dd></div>
            <div><dt>Admin</dt><dd>{{ $num($totalAdmin) }}</dd></div>
            <div><dt>Berita</dt><dd>{{ $num($totalBerita) }}</dd></div>
            <div><dt>Komentar</dt><dd>{{ $num($totalKomentar) }}</dd></div>
        </dl>
        <div class="menu-grid">
            <a href="{{ route('admin.users.index') }}" class="menu-item"><i class="bi bi-person menu-icon"></i><span>User</span></a>
            <a href="{{ route('admin.penggalang_dana.index') }}" class="menu-item"><i class="bi bi-people menu-icon"></i><span>Penggalang Dana</span></a>
            <a href="{{ route('admin.campaign.index') }}" class="menu-item"><i class="bi bi-megaphone menu-icon"></i><span>Campaign</span></a>
            <a href="{{ route('admin.donasi.index') }}" class="menu-item"><i class="bi bi-wallet2 menu-icon"></i><span>Donasi</span></a>
            <a href="{{ route('admin.payment.gateway.index') }}" class="menu-item"><i class="bi bi-credit-card menu-icon"></i><span>Payment</span></a>
            <a href="{{ route('admin.berita.index') }}" class="menu-item"><i class="bi bi-newspaper menu-icon"></i><span>Berita</span></a>
            <a href="{{ route('admin.filter.index') }}" class="menu-item"><i class="bi bi-funnel menu-icon"></i><span>Filter</span></a>
            <a href="{{ route('admin.testimoni.index') }}" class="menu-item"><i class="bi bi-chat-heart menu-icon"></i><span>Testimoni</span></a>
            <a href="{{ route('admin.komentar.index') }}" class="menu-item"><i class="bi bi-chat-dots menu-icon"></i><span>Komentar</span></a>
        </div>
    </section>

    @push('scripts')
        <script>
            (function () {
                var tabs = document.querySelectorAll('[data-dx-tab]');
                tabs.forEach(function (t) {
                    t.addEventListener('click', function () {
                        tabs.forEach(function (x) { var on = x === t; x.classList.toggle('is-active', on); x.setAttribute('aria-selected', String(on)); });
                        document.querySelectorAll('[data-dx-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-dx-panel') !== t.getAttribute('data-dx-tab'); });
                    });
                });
            })();
        </script>
    @endpush
@endsection
