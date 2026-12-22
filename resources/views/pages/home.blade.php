<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orangbaik.id - Platform Donasi dan Galang Dana Online</title>
    <meta name="description" content="Salurkan zakat, infak, sedekah, dan donasi melalui Orangbaik.id. Temukan campaign terpercaya dan ikut hadirkan kebaikan bagi sesama.">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <link rel="canonical" href="{{ route('home') }}">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Orangbaik.id">
    <meta property="og:title" content="Orangbaik.id - Platform Donasi dan Galang Dana Online">
    <meta property="og:description" content="Salurkan zakat, infak, sedekah, dan donasi melalui Orangbaik.id. Temukan campaign terpercaya dan ikut hadirkan kebaikan bagi sesama.">
    <meta property="og:url" content="{{ route('home') }}">
    <meta name="twitter:card" content="summary">

    <script type="application/ld+json">
        @php
            echo json_encode([
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'Organization',
                        '@id' => url('/') . '#organization',
                        'name' => 'Orangbaik.id',
                        'url' => url('/'),
                        'description' => "Platform donasi dan galang dana online yang dikelola Yayasan Dompet Al-Qur'an Indonesia.",
                    ],
                    [
                        '@type' => 'WebSite',
                        '@id' => url('/') . '#website',
                        'url' => url('/'),
                        'name' => 'Orangbaik.id',
                        'inLanguage' => 'id-ID',
                        'publisher' => ['@id' => url('/') . '#organization'],
                        'potentialAction' => [
                            '@type' => 'SearchAction',
                            'target' => url('/search') . '?q={search_term_string}',
                            'query-input' => 'required name=search_term_string',
                        ],
                    ],
                ],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
        @endphp
    </script>

    @include('components.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ filemtime(public_path('css/global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/header-footer.css') }}?v={{ filemtime(public_path('css/header-footer.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/home.css') }}?v={{ filemtime(public_path('css/home.css')) }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>

<body>

    @php
        // Hanya untuk tampilan: icon kategori, statistik donasi (status SETTLEMENT), testimoni
        $iconKategori = fn($nama) => 'assets/' . match (strtolower($nama)) {
            'zakat' => 'zakat',
            'wakaf' => 'wakaf',
            'infaq' => 'infaq',
            'kemanusiaan' => 'kemanusiaan',
            'sedekah rutin' => 'sedekah-rutin',
            default => 'lainnya',
        } . '.svg';

        $statistik = function ($campaign) {
            $terkumpul = (int) ($campaign->settled_donations_sum ?? 0);
            $totalDonatur = (int) ($campaign->settled_donations_count ?? 0);
            $persen = $campaign->target_donasi
                ? min(100, ($terkumpul / $campaign->target_donasi) * 100)
                : 0;
            return [$terkumpul, $totalDonatur, $persen];
        };

        $testimoni = $testimoni ?? collect();
    @endphp

    @include('components.header')

    @if (session('success') || session('error'))
        <div class="container" style="margin-top: 16px; margin-bottom: 8px;">
            @if (session('success'))
                <div style="background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; padding: 12px 18px; border-radius: 10px; font-weight: 500; display: flex; align-items: center; gap: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.04);">
                    <i class="bi bi-check-circle-fill" style="color: #10b981; font-size: 1.1rem;"></i>
                    <span>{{ session('success') }}</span>
                </div>
            @endif
            @if (session('error'))
                <div style="background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; padding: 12px 18px; border-radius: 10px; font-weight: 500; display: flex; align-items: center; gap: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.04);">
                    <i class="bi bi-exclamation-triangle-fill" style="color: #ef4444; font-size: 1.1rem;"></i>
                    <span>{{ session('error') }}</span>
                </div>
            @endif
        </div>
    @endif

    <main class="main">

        {{-- HERO --}}
        <section class="hero-section">
            <div class="container hero-layout {{ count($berita) === 0 ? 'is-single' : '' }}">
                <div class="hero-card hero-main-slider">
                    @foreach ($heroCampaigns as $index => $campaign)
                        <div class="hero-slide {{ $index === 0 ? 'active' : '' }}">
                            <a href="{{ $campaign->public_url }}">
                                <img src="{{ asset('storage/' . $campaign->thumbnail) }}" alt="{{ $campaign->judul }}">
                            </a>
                        </div>
                    @endforeach

                    @if (count($heroCampaigns) === 0)
                        {{-- Tanpa campaign kurasi admin: panel merek, bukan kotak kosong --}}
                        <div class="hero-slide active">
                            <div class="hero-welcome">
                                <h1>Berbagi kebaikan jadi lebih mudah</h1>
                                <p>Salurkan donasi, zakat, infak, dan sedekah untuk program yang kamu pedulikan.</p>
                                <div class="hero-welcome-actions">
                                    <a href="{{ route('donasi') }}" class="hero-welcome-primary">Donasi Sekarang</a>
                                    <a href="{{ route('tentang') }}" class="hero-welcome-secondary">Tentang Kami</a>
                                </div>
                            </div>
                        </div>
                    @endif

                    <div class="hero-dots"></div>
                </div>

                <div class="hero-side-slider">
                    @foreach ($berita as $index => $news)
                        <a href="{{ route('berita.show', $news->custom_slug ?? $news->slug) }}"
                            class="hero-side-card {{ $index === 0 ? 'active' : '' }}">
                            <img src="{{ asset('storage/' . $news->thumbnail) }}" alt="{{ $news->judul }}">

                            <div class="hero-side-body">
                                <span>Berita</span>
                                <h3>{{ $news->judul }}</h3>
                            </div>
                        </a>
                    @endforeach

                    <div class="hero-side-dots"></div>
                </div>
            </div>
        </section>

        {{-- STATISTIK (hanya donasi terverifikasi / settlement) --}}
        @if (($stats['donations'] ?? 0) > 0)
            <section class="home-stats" aria-label="Ringkasan kebaikan">
                <div class="container">
                    <dl class="home-stats-list">
                        <div><dt>Donasi terkumpul</dt><dd>Rp {{ number_format($stats['amount'], 0, ',', '.') }}</dd></div>
                        <div><dt>Donasi berhasil</dt><dd>{{ number_format($stats['donations'], 0, ',', '.') }}</dd></div>
                        <div><dt>Campaign aktif</dt><dd>{{ number_format($stats['campaigns'], 0, ',', '.') }}</dd></div>
                    </dl>
                </div>
            </section>
        @endif

        {{-- KATEGORI --}}
        <section class="section">
            <div class="container">
                <h2 class="section-title">Yuk, Berbuat Baik Hari Ini!</h2>

                <div class="category-grid">
                    @foreach ($kategori as $item)
                        <a href="{{ route('donasi', ['kategori' => $item->id]) }}"
                            class="category-item {{ request('kategori') == $item->id ? 'active' : '' }}">
                            <div class="category-icon">
                                <img src="{{ asset($iconKategori($item->nama_kategori)) }}"
                                    alt="{{ $item->nama_kategori }}">
                            </div>
                            <p>{{ $item->nama_kategori }}</p>
                        </a>
                    @endforeach

                    @unless ($kategori->contains(fn ($item) => strcasecmp($item->nama_kategori, 'Lainnya') === 0))
                    <a href="{{ route('donasi') }}"
                        class="category-item {{ request()->filled('kategori') ? '' : 'active' }}">
                        <div class="category-icon">
                            <img src="{{ asset('assets/lainnya.svg') }}" alt="Semua Campaign">
                        </div>
                        <p>Lainnya</p>
                    </a>
                    @endunless
                </div>
            </div>
        </section>

        {{-- DARURAT --}}
        <section class="section section-band section-tone tone-danger donasi-campaign-section">
            <div class="container">
                <h2 class="section-title">Darurat! Bantu Sekarang</h2>

                @if (count($darurat) > 0)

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
                            Saat ini belum ada penggalangan yang bersifat mendesak.
                        </p>
                    </div>

                @endif
            </div>
        </section>

        {{-- YANG BARU --}}
        <section class="section section-new section-tone tone-secondary">
            <div class="container">
                <h2 class="section-title new-title">Yuk, Lihat yang Baru!</h2>

                @if (count($campaignTerbaru) > 0)

                    <div class="new-grid">
                        @foreach ($campaignTerbaru as $campaign)
                            @php [$terkumpul, $totalDonatur, $persen] = $statistik($campaign); @endphp

                            <a href="{{ $campaign->public_url }}" class="new-item">
                                <img src="{{ asset('storage/' . $campaign->thumbnail) }}" alt="{{ $campaign->judul }}"
                                    loading="lazy">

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
                            Campaign yang baru dibuat akan muncul di sini.
                        </p>
                    </div>

                @endif
            </div>
        </section>

        {{-- PEMBERDAYAAN --}}
        <section class="section section-band section-tone tone-success donasi-campaign-section">
            <div class="container">
                <h2 class="section-title">Pemberdayaan Berkelanjutan</h2>

                @if (count($pemberdayaan) > 0)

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
                            Program pemberdayaan berkelanjutan akan tampil di sini.
                        </p>
                    </div>

                @endif
            </div>
        </section>

        {{-- CAMPAIGN LAINNYA --}}
        <section class="section section-band section-tone tone-primary donasi-campaign-section">
            <div class="container">
                <h2 class="section-title">Campaign Lainnya</h2>

                @if (count($campaigns) > 0)

                    <div class="campaign-grid">
                        @foreach ($campaigns as $campaign)
                            <x-campaign-card :campaign="$campaign" />
                        @endforeach
                    </div>

                @else

                    <div class="empty-state">
                        <span class="empty-state-icon" aria-hidden="true">
                            <i class="bi bi-collection"></i>
                        </span>

                        <h3 class="empty-state-title">Belum ada campaign lainnya</h3>

                        <p class="empty-state-text">
                            Campaign lain akan muncul di sini.
                        </p>
                    </div>

                @endif
            </div>
        </section>

        {{-- TESTIMONIAL --}}
        <section class="section testimonial">
            <div class="container">
                <h2 class="section-title">Apa Kata Mereka?</h2>

                <div class="testimonial-wrapper">
                    @forelse ($testimoni as $item)
                        <div class="testimonial-item {{ $loop->first ? 'is-active' : ($loop->index === 1 ? 'is-next' : 'is-hidden') }}"
                            data-index="{{ $loop->index }}">
                            <div class="testimonial-card">
                                <div class="testimonial-head">
                                    <img class="testimonial-avatar"
                                        src="{{ $item->foto_profil ? asset('storage/' . $item->foto_profil) : asset('assets/logo.png') }}"
                                        alt="{{ $item->nama }}" loading="lazy">

                                    <div class="testimonial-person-info">
                                        <h3>{{ $item->nama }}</h3>
                                        <span>{{ $item->jabatan }}</span>
                                    </div>
                                </div>

                                <p class="testimonial-description">{{ $item->isi_testimoni }}</p>
                            </div>
                        </div>
                    @empty
                        <div class="testimonial-item is-active" data-index="0">
                            <div class="testimonial-card">
                                <div class="testimonial-head">
                                    <img class="testimonial-avatar" src="{{ asset('assets/logo.png') }}" alt="orangbaik.id"
                                        loading="lazy">

                                    <div class="testimonial-person-info">
                                        <h3>orangbaik.id</h3>
                                        <span>Platform Donasi</span>
                                    </div>
                                </div>

                                <p class="testimonial-description">
                                    orangbaik.id memudahkan kami untuk ikut berbagi dan mendukung program kebaikan.
                                </p>
                            </div>
                        </div>
                    @endforelse
                </div>

                @if ($testimoni->count() > 1)
                    <div class="testimonial-nav">
                        <button type="button" class="testimonial-arrow" data-dir="prev"
                            aria-label="Testimoni sebelumnya">‹</button>

                        <div class="testimonial-dots">
                            @foreach ($testimoni as $item)
                                <button type="button" class="testimonial-dot {{ $loop->first ? 'active' : '' }}"
                                    data-index="{{ $loop->index }}"
                                    aria-label="Lihat testimoni {{ $loop->iteration }}"></button>
                            @endforeach
                        </div>

                        <button type="button" class="testimonial-arrow" data-dir="next"
                            aria-label="Testimoni berikutnya">›</button>
                    </div>
                @endif
            </div>
        </section>

        {{-- KATEGORI FAVORIT --}}
        <section class="section tone-primary" id="kategori-favorit">
            <div class="container">
                <h2 class="section-title">Campaign Aktif</h2>

                <div class="category-grid category-grid-small">
                    @foreach ($kategori as $item)
                        <a href="{{ route('home', ['kategori' => $item->id]) }}#kategori-favorit"
                            class="category-item {{ request('kategori') == $item->id ? 'active' : '' }}">
                            <div class="category-icon">
                                <img src="{{ asset($iconKategori($item->nama_kategori)) }}"
                                    alt="{{ $item->nama_kategori }}">
                            </div>
                            <p>{{ $item->nama_kategori }}</p>
                        </a>
                    @endforeach

                    <a href="{{ route('home') }}#kategori-favorit"
                        class="category-item {{ request()->filled('kategori') ? '' : 'active' }}">
                        <div class="category-icon">
                            <img src="{{ asset('assets/lainnya.svg') }}" alt="Semua Campaign">
                        </div>
                        <p>Semua</p>
                    </a>
                </div>

                @if (count($campaignAktif) > 0)

                    <div class="list-campaign">
                        @foreach ($campaignAktif as $campaign)
                            <x-campaign-card :campaign="$campaign" variant="list" />
                        @endforeach
                    </div>

                @else

                    <div class="empty-state">
                        <span class="empty-state-icon" aria-hidden="true">
                            <i class="bi bi-collection"></i>
                        </span>

                        <h3 class="empty-state-title">Belum ada campaign aktif</h3>

                        <p class="empty-state-text">
                            {{ request()->filled('kategori')
                                ? 'Belum ada campaign pada kategori ini.'
                                : 'Semua campaign yang sedang aktif akan muncul di sini.' }}
                        </p>
                    </div>

                @endif
            </div>
        </section>

        {{-- AJAKAN MENGGALANG DANA --}}
        <section class="section home-cta">
            <div class="container">
                <div class="home-cta-box">
                    <div>
                        <h2>Punya program kebaikan?</h2>
                        <p>Daftar sebagai penggalang dana dan ajak lebih banyak orang ikut membantu.</p>
                    </div>
                    <a href="{{ auth()->check() ? route('profile.user') : route('register') }}" class="btn btn-primary">
                        Mulai Galang Dana
                    </a>
                </div>
            </div>
        </section>

    </main>

    {{-- FLOATING WHATSAPP BUTTON --}}
    @if (env('ENABLE_WA_FLOATING', true))
        <div class="floating-wa-container">
            <a href="https://wa.me/{{ env('WHATSAPP_NUMBER', '628998031318') }}?text={{ urlencode(env('WHATSAPP_MESSAGE', 'Halo tim orangbaik.id, saya mau bertanya mengenai...')) }}"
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

    <script src="{{ asset('js/header.js') }}?v={{ filemtime(public_path('js/header.js')) }}"></script>
    <script src="{{ asset('js/home.js') }}"></script>

    {{-- Testimonial carousel --}}
    <script>
        (() => {
            const wrapper = document.querySelector('.testimonial-wrapper');
            if (!wrapper) return;

            const items = [...wrapper.querySelectorAll('.testimonial-item')];
            const dots = [...document.querySelectorAll('.testimonial-dot')];
            const arrows = [...document.querySelectorAll('.testimonial-arrow')];
            const total = items.length;
            if (total <= 1) return;

            const states = { '0': 'is-active', '-1': 'is-prev', '1': 'is-next' };
            let current = 0;
            let timer = null;
            let startX = 0;

            // jarak item ke slide aktif, melingkar (infinite loop)
            const offsetOf = (i) => {
                let d = (i - current) % total;
                if (d > total / 2) d -= total;
                if (d < -total / 2) d += total;
                return d;
            };

            const render = () => {
                items.forEach((item, i) => {
                    item.classList.remove('is-active', 'is-prev', 'is-next', 'is-hidden');
                    item.classList.add(states[offsetOf(i)] ?? 'is-hidden');
                });
                dots.forEach((dot, i) => dot.classList.toggle('active', i === current));
            };

            const goTo = (i) => {
                current = (i + total) % total;
                render();
            };

            const startAuto = () => {
                clearInterval(timer);
                timer = setInterval(() => goTo(current + 1), 5000);
            };

            const stopAuto = () => clearInterval(timer);

            const goByUser = (i) => {
                goTo(i);
                startAuto();
            };

            dots.forEach((dot) => dot.addEventListener('click', () => goByUser(+dot.dataset.index)));
            arrows.forEach((btn) =>
                btn.addEventListener('click', () => goByUser(current + (btn.dataset.dir === 'next' ? 1 : -1)))
            );

            // pause saat hover, geser (swipe) di layar sentuh
            wrapper.addEventListener('mouseenter', stopAuto);
            wrapper.addEventListener('mouseleave', startAuto);

            wrapper.addEventListener('touchstart', (e) => {
                startX = e.touches[0].clientX;
                stopAuto();
            }, { passive: true });

            wrapper.addEventListener('touchend', (e) => {
                const diffX = startX - e.changedTouches[0].clientX;
                if (Math.abs(diffX) > 40) goTo(current + (diffX > 0 ? 1 : -1));
                startAuto();
            }, { passive: true });

            render();
            startAuto();
        })();
    </script>

</body>

</html>
