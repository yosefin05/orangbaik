@php
    // Kategori yang dipilih (dari ?kategori= atau ?kategori[]=), cocok slug ATAU id.
    $kategoriTerpilih = $kategori->filter(
        fn ($item) => $kategoriValues->contains((string) $item->slug)
            || $kategoriValues->contains((string) $item->id)
    )->values();

    // Mode "satu kategori" (judul di header mobile) hanya bila tepat satu dipilih.
    $kategoriAktif = $kategoriTerpilih->count() === 1 ? $kategoriTerpilih->first() : null;

    // Ikon kategori (dipakai grid kategori & panel filter)
    $kategoriIcons = [
        'zakat' => 'assets/zakat.svg',
        'wakaf' => 'assets/wakaf.svg',
        'infaq' => 'assets/infaq.svg',
        'kemanusiaan' => 'assets/kemanusiaan.svg',
        'sedekah rutin' => 'assets/sedekah-rutin.svg',
    ];

    // Status filter aktif (untuk tombol & badge di bar filter)
    $jumlahKategori = $kategoriTerpilih->count();
    $jumlahJenis = count($selectedJenis);
    $jumlahFilter = count($selectedFilterIds);

    $adaFilter = $kategoriValues->isNotEmpty()
        || $jumlahJenis > 0
        || $jumlahFilter > 0
        || request()->filled('penggalang_id')
        || request()->filled('q')
        || request()->filled('search');

    $jenisOptions = [
        'individu' => ['Individu', 'bi-person'],
        'organisasi' => ['Organisasi', 'bi-building'],
        'yayasan_lembaga' => ['Yayasan/Lembaga', 'bi-bank'],
        'komunitas' => ['Komunitas', 'bi-people'],
    ];
@endphp

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
        $donasiSeoTitle = $kategoriAktif?->nama_kategori
            ? 'Donasi ' . $kategoriAktif->nama_kategori . ' Online - Orangbaik.id'
            : 'Donasi Online - Temukan Campaign Kebaikan | Orangbaik.id';
    @endphp
    <title>{{ $donasiSeoTitle }}</title>
    <meta name="description" content="Temukan berbagai campaign donasi untuk pendidikan, kemanusiaan, sosial, zakat, infak, dan sedekah. Pilih program kebaikan dan salurkan bantuan melalui Orangbaik.id.">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <link rel="canonical" href="{{ route('donasi') }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Orangbaik.id">
    <meta property="og:title" content="{{ $donasiSeoTitle }}">
    <meta property="og:description" content="Temukan berbagai campaign donasi dan salurkan kebaikan melalui Orangbaik.id.">
    <meta property="og:url" content="{{ route('donasi') }}">

    @include('components.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ filemtime(public_path('css/global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/header-footer.css') }}">
    <link rel="stylesheet" href="{{ asset('css/home.css') }}?v={{ filemtime(public_path('css/home.css')) }}">
</head>

<body>

    {{-- headerTitle: bila terisi, header (mobile) menampilkan nama kategori
         menggantikan search bar --}}
    @include('components.header', [
        'headerTitle' => $kategoriAktif?->nama_kategori,
        'headerIcon'  => $kategoriAktif
            ? ($kategoriIcons[strtolower($kategoriAktif->nama_kategori)] ?? 'assets/lainnya.svg')
            : null,
    ])

    <main class="main donasi-page">

        {{-- ==========================================
            1. FILTER DONASI
            Bar: Kategori (pilih satu) • Jenis penggalang (pilih satu)
                 • Filter (checklist)
            Desktop: Kategori & Jenis = dropdown di bawah tombol;
                     Filter = chip pilihan inline (tanpa dropdown).
            Mobile : ketiganya bottom sheet.
            Semua input satu <form>.
        =========================================== --}}
        <section class="donasi-filter-section" id="donasiFilter">
            <div class="container">

                <form
                    action="{{ route('donasi') }}"
                    method="GET"
                    id="filterForm"
                    class="donasi-filter-form"
                >

                    {{-- pertahankan filter penggalang bila datang dari profil penggalang --}}
                    @if (request()->filled('penggalang_id'))
                        <input type="hidden" name="penggalang_id" value="{{ request('penggalang_id') }}">
                    @endif

                    {{-- pertahankan kata kunci pencarian saat filter diterapkan --}}
                    @php $kataKunci = request('q', request('search')); @endphp
                    @if (is_string($kataKunci) && $kataKunci !== '')
                        <input type="hidden" name="q" value="{{ $kataKunci }}">
                    @endif

                    <div class="filter-bar">

                        {{-- ---------- KATEGORI (pilih satu) ---------- --}}
                        <div class="filter-item" data-filter-item>

                            <button
                                type="button"
                                class="filter-trigger {{ $jumlahKategori > 0 ? 'is-active' : '' }}"
                                data-filter-trigger
                                aria-haspopup="dialog"
                                aria-expanded="false"
                                aria-controls="filterPanelKategori"
                            >
                                <i class="bi bi-grid filter-trigger-icon"></i>
                                <span class="filter-trigger-text">
                                    {{ $kategoriAktif?->nama_kategori ?? 'Kategori' }}
                                </span>
                                @if ($jumlahKategori > 1)
                                    <span class="filter-trigger-count">{{ $jumlahKategori }}</span>
                                @endif
                                <i class="bi bi-chevron-down filter-trigger-caret"></i>
                            </button>

                            <div
                                class="filter-panel"
                                id="filterPanelKategori"
                                role="dialog"
                                aria-modal="true"
                                aria-labelledby="filterTitleKategori"
                                aria-hidden="true"
                                tabindex="-1"
                            >
                                <div class="filter-panel-head">
                                    <h2 id="filterTitleKategori">Pilih kategori</h2>

                                    <button type="button" class="filter-close" data-filter-close aria-label="Tutup">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </div>

                                <div class="filter-panel-body">

                                    @foreach ($kategori as $item)
                                        <label class="filter-option">
                                            <input
                                                type="checkbox"
                                                name="kategori[]"
                                                value="{{ $item->slug }}"
                                                {{ $kategoriTerpilih->contains('id', $item->id) ? 'checked' : '' }}
                                            >
                                            <span class="filter-option-main">
                                                <img
                                                    class="filter-option-icon"
                                                    src="{{ asset($kategoriIcons[strtolower($item->nama_kategori)] ?? 'assets/lainnya.svg') }}"
                                                    alt=""
                                                >
                                                <span>{{ $item->nama_kategori }}</span>
                                            </span>
                                            <span class="filter-option-mark is-check" aria-hidden="true"></span>
                                        </label>
                                    @endforeach

                                </div>

                                <div class="filter-panel-foot">
                                    <button type="button" class="btn btn-outline btn-sm" data-filter-clear>Atur ulang</button>
                                    <button type="submit" class="btn btn-primary btn-sm">Terapkan</button>
                                </div>
                            </div>

                        </div>

                        {{-- ---------- JENIS PENGGALANG (pilih satu) ---------- --}}
                        <div class="filter-item" data-filter-item>

                            <button
                                type="button"
                                class="filter-trigger {{ $jumlahJenis > 0 ? 'is-active' : '' }}"
                                data-filter-trigger
                                aria-haspopup="dialog"
                                aria-expanded="false"
                                aria-controls="filterPanelJenis"
                            >
                                <i class="bi bi-people filter-trigger-icon"></i>
                                <span class="filter-trigger-text">
                                    {{ $jumlahJenis === 1 ? $jenisOptions[$selectedJenis[0]][0] : 'Jenis' }}
                                </span>
                                @if ($jumlahJenis > 1)
                                    <span class="filter-trigger-count">{{ $jumlahJenis }}</span>
                                @endif
                                <i class="bi bi-chevron-down filter-trigger-caret"></i>
                            </button>

                            <div
                                class="filter-panel"
                                id="filterPanelJenis"
                                role="dialog"
                                aria-modal="true"
                                aria-labelledby="filterTitleJenis"
                                aria-hidden="true"
                                tabindex="-1"
                            >
                                <div class="filter-panel-head">
                                    <h2 id="filterTitleJenis">Jenis penggalang</h2>

                                    <button type="button" class="filter-close" data-filter-close aria-label="Tutup">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </div>

                                <div class="filter-panel-body">

                                    @foreach ($jenisOptions as $value => [$label, $icon])
                                        <label class="filter-option">
                                            <input
                                                type="checkbox"
                                                name="jenis[]"
                                                value="{{ $value }}"
                                                {{ in_array($value, $selectedJenis, true) ? 'checked' : '' }}
                                            >
                                            <span class="filter-option-main">
                                                <span class="filter-option-glyph">
                                                    <i class="bi {{ $icon }}"></i>
                                                </span>
                                                <span>{{ $label }}</span>
                                            </span>
                                            <span class="filter-option-mark is-check" aria-hidden="true"></span>
                                        </label>
                                    @endforeach

                                </div>

                                <div class="filter-panel-foot">
                                    <button type="button" class="btn btn-outline btn-sm" data-filter-clear>Atur ulang</button>
                                    <button type="submit" class="btn btn-primary btn-sm">Terapkan</button>
                                </div>
                            </div>

                        </div>

                        {{-- ---------- FILTER (checklist) ----------
                             Mobile : tombol + bottom sheet.
                             Desktop: tombol disembunyikan, pilihan tampil
                                      langsung sebagai chip (lihat .is-inline). --}}
                        <div class="filter-item is-inline" data-filter-item data-filter-inline>

                            <span class="filter-inline-label">
                                <i class="bi bi-funnel"></i>
                                Filter
                            </span>

                            <button
                                type="button"
                                class="filter-trigger {{ $jumlahFilter > 0 ? 'is-active' : '' }}"
                                data-filter-trigger
                                aria-haspopup="dialog"
                                aria-expanded="false"
                                aria-controls="filterPanelFilter"
                            >
                                <i class="bi bi-funnel filter-trigger-icon"></i>
                                <span class="filter-trigger-text">Filter</span>

                                @if ($jumlahFilter > 0)
                                    <span class="filter-trigger-count">{{ $jumlahFilter }}</span>
                                @endif

                                <i class="bi bi-chevron-down filter-trigger-caret"></i>
                            </button>

                            <div
                                class="filter-panel"
                                id="filterPanelFilter"
                                role="dialog"
                                aria-modal="true"
                                aria-labelledby="filterTitleFilter"
                                aria-hidden="true"
                                tabindex="-1"
                            >
                                <div class="filter-panel-head">
                                    <h2 id="filterTitleFilter">Filter campaign</h2>

                                    <button type="button" class="filter-close" data-filter-close aria-label="Tutup">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </div>

                                <div class="filter-panel-body">

                                    @forelse ($filters as $filter)
                                        <label class="filter-option">
                                            <input
                                                type="checkbox"
                                                name="filter_ids[]"
                                                value="{{ $filter->id }}"
                                                {{ in_array($filter->id, $selectedFilterIds) ? 'checked' : '' }}
                                            >
                                            <span class="filter-option-main">
                                                <span>{{ $filter->nama_filter }}</span>
                                            </span>
                                            <span class="filter-option-mark is-check" aria-hidden="true"></span>
                                        </label>
                                    @empty
                                        <p class="filter-empty">Belum ada filter tersedia.</p>
                                    @endforelse

                                </div>

                                <div class="filter-panel-foot">
                                    <button type="button" class="btn btn-outline btn-sm" data-filter-clear>Atur ulang</button>
                                    <button type="submit" class="btn btn-primary btn-sm">Terapkan</button>
                                </div>
                            </div>

                        </div>

                        {{-- Hapus semua filter --}}
                        @if ($adaFilter)
                            <a
                                href="{{ route('donasi') }}"
                                class="filter-reset"
                                aria-label="Hapus semua filter"
                            >
                                <i class="bi bi-x-lg"></i>
                                <span>Hapus semua</span>
                            </a>
                        @endif

                    </div>

                    {{-- penangkap klik di luar panel --}}
                    <div class="filter-backdrop" data-filter-backdrop></div>

                </form>

                {{-- Filter yang sedang aktif; tiap chip dapat dilepas satu per satu --}}
                @if ($adaFilter)
                    @php
                        $chipBase = request()->except(['page', 'kategori', 'jenis', 'jenis_penggalang', 'filter_ids']);
                        $kategoriSlugs = $kategoriTerpilih->map(fn ($k) => (string) ($k->slug ?: $k->id))->values()->all();
                        $chipQuery = fn (array $ganti) => route('donasi', array_filter(
                            array_merge($chipBase, ['kategori' => $kategoriSlugs, 'jenis' => $selectedJenis, 'filter_ids' => $selectedFilterIds], $ganti),
                            fn ($v) => $v !== null && $v !== [] && $v !== ''
                        ));
                        $kataKunci = request('q', request('search'));
                    @endphp
                    <div class="active-filters" aria-label="Filter aktif">
                        @foreach ($kategoriTerpilih as $item)
                            <a class="active-chip" href="{{ $chipQuery(['kategori' => array_values(array_diff($kategoriSlugs, [(string) ($item->slug ?: $item->id)]))]) }}" aria-label="Lepas kategori {{ $item->nama_kategori }}">
                                {{ $item->nama_kategori }} <i class="bi bi-x-lg" aria-hidden="true"></i>
                            </a>
                        @endforeach
                        @foreach ($selectedJenis as $value)
                            <a class="active-chip" href="{{ $chipQuery(['jenis' => array_values(array_diff($selectedJenis, [$value]))]) }}" aria-label="Lepas jenis {{ $jenisOptions[$value][0] }}">
                                {{ $jenisOptions[$value][0] }} <i class="bi bi-x-lg" aria-hidden="true"></i>
                            </a>
                        @endforeach
                        @if (is_string($kataKunci) && $kataKunci !== '')
                            <a class="active-chip" href="{{ $chipQuery(['q' => null, 'search' => null]) }}" aria-label="Lepas pencarian">
                                “{{ \Illuminate\Support\Str::limit($kataKunci, 30) }}” <i class="bi bi-x-lg" aria-hidden="true"></i>
                            </a>
                        @endif
                    </div>
                @endif

            </div>
        </section>


        {{-- ==========================================
            2. KATEGORI DONASI
            - Tanpa kategori terpilih (atau "Lainnya"): tampil ikon kategori
            - Kategori terpilih: ikon hilang, langsung ke campaign.
              Desktop menampilkan judul kategori ringkas;
              di mobile nama kategori ada di header.
        =========================================== --}}
        @if ($kategoriValues->isNotEmpty())

            <section class="donasi-kategori-bar {{ $kategoriAktif ? '' : 'is-multi' }}">
                <div class="container">
                    <div class="donasi-kategori-title">
                        <h1>{{ $kategoriTerpilih->isNotEmpty() ? $kategoriTerpilih->pluck('nama_kategori')->join(', ') : 'Kategori tidak ditemukan' }}</h1>

                        <a href="{{ route('donasi') }}">
                            <i class="bi bi-grid"></i>
                            Semua kategori
                        </a>
                    </div>
                </div>
            </section>

        @else

            <section class="donasi-category-section">
                <div class="container">

                    <div class="category-grid">

                        @foreach ($kategori as $item)

                            @php
                                $namaKategori = strtolower($item->nama_kategori);
                                $icon = $kategoriIcons[$namaKategori] ?? 'assets/lainnya.svg';
                            @endphp

                            <a
                                href="{{ route('donasi', ['kategori' => $item->slug]) }}"
                                class="category-item"
                            >
                                <div class="category-icon">
                                    <img
                                        src="{{ asset($icon) }}"
                                        alt="{{ $item->nama_kategori }}"
                                    >
                                </div>

                                <p>{{ $item->nama_kategori }}</p>
                            </a>

                        @endforeach

                        {{-- Kategori lainnya (dilewati bila sudah ada di data) --}}
                        @unless ($kategori->contains(fn ($item) => strcasecmp($item->nama_kategori, 'Lainnya') === 0))
                        <a
                            href="{{ route('donasi') }}"
                            class="category-item"
                        >
                            <div class="category-icon">
                                <img
                                    src="{{ asset('assets/lainnya.svg') }}"
                                    alt="Lainnya"
                                >
                            </div>

                            <p>Lainnya</p>
                        </a>
                        @endunless

                    </div>

                </div>
            </section>

        @endif


        {{-- ==========================================
            3. CAMPAIGN DARURAT
        =========================================== --}}
        <section class="section section-band section-tone tone-danger donasi-campaign-section is-campaign-slider">
            <div class="container">

                <h2 class="section-title">
                    Campaign Darurat
                </h2>

                @if ($darurat->isNotEmpty())

                    <div class="campaign-grid">

                        @foreach ($darurat as $campaign)
                            <x-campaign-card :campaign="$campaign" />
                        @endforeach

                    </div>

                @else

                    <div class="empty-state">
                        <span class="empty-state-icon" aria-hidden="true">
                            <i class="bi bi-lightning-charge"></i>
                        </span>

                        <h3 class="empty-state-title">Belum ada campaign darurat</h3>

                        <p class="empty-state-text">
                            {{ $adaFilter
                                ? 'Tidak ada hasil untuk filter yang dipilih.'
                                : 'Saat ini belum ada penggalangan yang bersifat mendesak.' }}
                        </p>

                        @if ($adaFilter)
                            <div class="empty-state-action">
                                <a href="{{ route('donasi') }}" class="btn btn-outline btn-sm">Hapus filter</a>
                            </div>
                        @endif
                    </div>

                @endif

            </div>
        </section>


        {{-- ==========================================
            4. CAMPAIGN TERBARU
            Di mobile: hanya thumbnail (judul disembunyikan secara visual)
        =========================================== --}}
        <section class="section section-new section-tone tone-secondary">
            <div class="container">

                <h2 class="section-title new-title">Yuk, Lihat yang Baru!</h2>

                @if ($campaignTerbaru->isNotEmpty())

                    <div class="new-grid">
                        @foreach ($campaignTerbaru as $campaign)
                            @php
                                // HANYA donasi dengan status SETTLEMENT
                                $donasiSettlement = $campaign->donasi->filter(function ($donasi) {
                                    return $donasi->pembayaran && $donasi->pembayaran->transaction_status === 'settlement';
                                });
                                $terkumpul = $donasiSettlement->sum('nominal');
                                $totalDonatur = $donasiSettlement->count();
                                $persen = $campaign->target_donasi
                                    ? min(100, ($terkumpul / $campaign->target_donasi) * 100)
                                    : 0;
                            @endphp

                            <a href="{{ $campaign->public_url }}" class="new-item">
                                <img
                                    src="{{ asset('storage/' . $campaign->thumbnail) }}"
                                    alt="{{ $campaign->judul }}"
                                    loading="lazy"
                                >

                                <div class="new-item-overlay">
                                    <h3>{{ $campaign->judul }}</h3>
                                    <p>{{ $campaign->penggalangDana->nama_penggalang }}</p>

                                    <div class="new-item-price">
                                        <strong>Rp {{ number_format($terkumpul, 0, ',', '.') }}</strong>
                                        <span>Terkumpul</span>
                                    </div>

                                    <div class="progress">
                                        <div class="progress-fill" style="width: {{ $persen }}%;"></div>
                                    </div>

                                    <div class="new-item-meta">
                                        <span>{{ $totalDonatur }} Donatur</span>
                                        <span>{{ round($persen) }}%</span>
                                    </div>
                                </div>
                            </a>
                        @endforeach
                    </div>

                @else

                    <div class="empty-state">
                        <span class="empty-state-icon" aria-hidden="true">
                            <i class="bi bi-clock-history"></i>
                        </span>

                        <h3 class="empty-state-title">Belum ada campaign terbaru</h3>

                        <p class="empty-state-text">
                            {{ $adaFilter
                                ? 'Tidak ada hasil untuk filter yang dipilih.'
                                : 'Campaign yang baru dibuat akan muncul di sini.' }}
                        </p>

                        @if ($adaFilter)
                            <div class="empty-state-action">
                                <a href="{{ route('donasi') }}" class="btn btn-outline btn-sm">Hapus filter</a>
                            </div>
                        @endif
                    </div>

                @endif

            </div>
        </section>


        {{-- ==========================================
            5. PEMBERDAYAAN BERKELANJUTAN
        =========================================== --}}
        <section class="section section-band section-tone tone-success donasi-campaign-section is-campaign-slider">
            <div class="container">

                <h2 class="section-title">
                    Pemberdayaan Berkelanjutan
                </h2>

                @if ($pemberdayaan->isNotEmpty())

                    <div class="campaign-grid">

                        @foreach ($pemberdayaan as $campaign)
                            <x-campaign-card :campaign="$campaign" />
                        @endforeach

                    </div>

                @else

                    <div class="empty-state">
                        <span class="empty-state-icon" aria-hidden="true">
                            <i class="bi bi-graph-up"></i>
                        </span>

                        <h3 class="empty-state-title">Belum ada program pemberdayaan</h3>

                        <p class="empty-state-text">
                            {{ $adaFilter
                                ? 'Tidak ada hasil untuk filter yang dipilih.'
                                : 'Program pemberdayaan berkelanjutan akan tampil di sini.' }}
                        </p>

                        @if ($adaFilter)
                            <div class="empty-state-action">
                                <a href="{{ route('donasi') }}" class="btn btn-outline btn-sm">Hapus filter</a>
                            </div>
                        @endif
                    </div>

                @endif

            </div>
        </section>


        {{-- ==========================================
            6. CAMPAIGN LAINNYA
            Model list (sama seperti "Pilih Kategori Favoritmu" di landing)
        =========================================== --}}
        <section class="section section-tone tone-primary donasi-campaign-section is-campaign-static" id="campaign-lainnya">
            <div class="container">

                <h2 class="section-title">
                    Campaign Lainnya
                </h2>

                @if ($campaigns->isNotEmpty())

                    <div class="campaign-grid">

                        @foreach ($campaigns as $campaign)
                            <x-campaign-card :campaign="$campaign" />
                        @endforeach

                    </div>

                {{ $campaigns->onEachSide(1)->links('vendor.pagination.orangbaik') }}

                @else

                    <div class="empty-state">
                        <span class="empty-state-icon" aria-hidden="true">
                            <i class="bi bi-collection"></i>
                        </span>

                        <h3 class="empty-state-title">Belum ada campaign lainnya</h3>

                        <p class="empty-state-text">
                            {{ $adaFilter
                                ? 'Tidak ada hasil untuk filter yang dipilih.'
                                : 'Campaign lain akan muncul di sini.' }}
                        </p>

                        @if ($adaFilter)
                            <div class="empty-state-action">
                                <a href="{{ route('donasi') }}" class="btn btn-outline btn-sm">Hapus filter</a>
                            </div>
                        @endif
                    </div>

                @endif

            </div>
        </section>


        <section class="section section-tone tone-primary donasi-campaign-section">
            <div class="container">
                <h2 class="section-title">Campaign Aktif</h2>
                @if ($campaignAktif->isNotEmpty())
                    <div class="list-campaign">
                        @foreach ($campaignAktif as $campaign)
                            <x-campaign-card :campaign="$campaign" variant="list" />
                        @endforeach
                    </div>
                @else
                    <div class="empty-state">
                        <h3 class="empty-state-title">Belum ada campaign aktif</h3>
                        <p class="empty-state-text">{{ $adaFilter ? 'Tidak ada hasil untuk filter yang dipilih.' : 'Campaign aktif akan muncul di sini.' }}</p>
                        @if ($adaFilter)
                            <div class="empty-state-action"><a href="{{ route('donasi') }}" class="btn btn-outline btn-sm">Hapus filter</a></div>
                        @endif
                    </div>
                @endif
            </div>
        </section>

    </main>


    {{-- ==========================================
        7. WHATSAPP FLOATING
    =========================================== --}}
    @if (env('ENABLE_WA_FLOATING', true))
        <div class="floating-wa-container">
            <a href="https://wa.me/{{ env('WHATSAPP_NUMBER', '628998031318') }}?text={{ urlencode(env('WHATSAPP_MESSAGE', 'Halo tim OrangBaik.id, saya mau bertanya mengenai...')) }}"
                target="_blank" rel="noopener noreferrer" class="floating-wa-btn"
                aria-label="Hubungi Customer Service via WhatsApp">
                <div class="wa-icon-wrapper">
                    <i class="bi bi-whatsapp"></i>
                </div>
                <span class="wa-tooltip">Hubungi CS</span>
            </a>
        </div>
    @endif

    @include('components.footer')

    <script src="{{ asset('js/header.js') }}"></script>
    <script src="{{ asset('js/donasi.js') }}"></script>

    {{-- Desktop: chip filter langsung diterapkan saat dicentang.
         Di mobile (bottom sheet) tetap memakai tombol "Terapkan". --}}
    <script>
        (function () {
            var form = document.getElementById('filterForm');
            if (!form) return;

            var desktop = window.matchMedia('(min-width: 769px)');

            form.querySelectorAll('[data-filter-inline] input[type="checkbox"]').forEach(function (input) {
                input.addEventListener('change', function () {
                    if (!desktop.matches) return;

                    if (form.requestSubmit) {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                });
            });
        })();
    </script>
</body>
</html>
