<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    @php
        $newsSeoDescription = \Illuminate\Support\Str::limit(
            trim(preg_replace('/\\s+/', ' ', strip_tags($berita->isi ?? ''))),
            155,
            ''
        );
        $newsSeoDescription = $newsSeoDescription ?: 'Baca berita dan kabar terbaru dari Orangbaik.id.';
        $newsSeoUrl = route('berita.show', $berita->custom_slug ?: $berita->slug);
        $newsSeoImage = $berita->thumbnail ? asset('storage/' . $berita->thumbnail) : null;
    @endphp
    <title>{{ \Illuminate\Support\Str::limit($berita->judul, 55, '') }} - Orangbaik.id</title>
    <meta name="description" content="{{ $newsSeoDescription }}">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <link rel="canonical" href="{{ $newsSeoUrl }}">
    <meta property="og:type" content="article">
    <meta property="og:site_name" content="Orangbaik.id">
    <meta property="og:title" content="{{ $berita->judul }} - Orangbaik.id">
    <meta property="og:description" content="{{ $newsSeoDescription }}">
    <meta property="og:url" content="{{ $newsSeoUrl }}">
    @if ($newsSeoImage)
        <meta property="og:image" content="{{ $newsSeoImage }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:image" content="{{ $newsSeoImage }}">
    @else
        <meta name="twitter:card" content="summary">
    @endif
    <meta name="twitter:title" content="{{ $berita->judul }} - Orangbaik.id">
    <meta name="twitter:description" content="{{ $newsSeoDescription }}">
    <script type="application/ld+json">
        @php
            echo json_encode([
                '@context' => 'https://schema.org',
                '@type' => 'Article',
                'mainEntityOfPage' => [
                    '@type' => 'WebPage',
                    '@id' => $newsSeoUrl,
                ],
                'headline' => $berita->judul,
                'description' => $newsSeoDescription,
                'datePublished' => $berita->created_at?->toAtomString(),
                'dateModified' => ($berita->updated_at ?? $berita->created_at)?->toAtomString(),
                'author' => [
                    '@type' => 'Person',
                    'name' => $berita->user?->name ?: 'Tim Orangbaik.id',
                ],
                'publisher' => [
                    '@type' => 'Organization',
                    'name' => 'Orangbaik.id',
                    'url' => url('/'),
                ],
                'image' => $newsSeoImage,
                'inLanguage' => 'id-ID',
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
        @endphp
    </script>
    @include('components.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ filemtime(public_path('css/global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/header-footer.css') }}">
    <link rel="stylesheet" href="{{ asset('css/detail-berita.css') }}">
</head>

<body>
    @include('components.header')

    {{-- TOPBAR MOBILE (sama seperti campaign show): transparan di atas hero, solid saat scroll --}}
    <header class="news-topbar {{ $berita->thumbnail ? '' : 'is-solid' }}" id="newsTopbar">
        <button type="button" class="news-topbar-back" id="newsBack" aria-label="Kembali">
            <i class="bi bi-chevron-left" aria-hidden="true"></i>
        </button>
        <p class="news-topbar-title">{{ $berita->judul }}</p>
    </header>

    <main class="detail-news-page">
        <div class="container detail-news-container">
            <div class="detail-news-layout">
                {{-- MAIN CONTENT --}}
                <article class="news-detail-main {{ $berita->thumbnail ? '' : 'is-no-hero' }}">
                    @if ($berita->thumbnail)
                        <div class="news-hero-wrapper" id="newsHero">
                            <img src="{{ asset('storage/' . $berita->thumbnail) }}" alt="{{ $berita->judul }}"
                                class="news-hero-image">
                        </div>
                    @endif
                    <div class="content-title-share-row news-title-share-row">
                        <h1>{{ $berita->judul }}</h1>
                        <button type="button" class="btn-icon-action" onclick="shareNews()"
                            title="Bagikan berita" aria-label="Bagikan berita">
                            <i class="bi bi-share-fill" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div class="news-meta-row">
                        <span>OrangBaik</span>
                        <span>{{ $berita->created_at->translatedFormat('d F Y') }}</span>
                    </div>
                    <div class="news-content">
                        {!! \App\Support\RichText::clean($berita->isi) !!}
                    </div>
                    {{-- COMMENT --}}
                    <section class="comment-section">
                        <div class="comment-header">
                            <strong>Komentar</strong>
                            <span>{{ $berita->komentar->count() }}</span>
                        </div>
                        @guest
                            <div class="comment-login-box">
                                <p>
                                    Anda harus <a
                                        href="{{ route('login', ['redirect' => request()->fullUrl()]) }}">login</a>
                                    terlebih dahulu untuk memberikan komentar.
                                </p>
                            </div>
                        @endguest
                        @auth
                            <form action="{{ route('berita.komentar.store', $berita) }}" method="POST" class="comment-form"
                                id="commentForm" data-logged-in="{{ auth()->check() ? '1' : '0' }}"
                                data-login-url="{{ route('login') }}">
                                @csrf
                                <div class="comment-title">
                                    Tulis Komentar
                                </div>
                                <div class="comment-body">
                                    <textarea name="komentar" placeholder="Tulis komentar Anda di sini..."
                                        required></textarea>
                                    <button type="submit" class="comment-send" aria-label="Kirim komentar">
                                        <svg viewBox="0 0 24 24">
                                            <path d="M3 20L22 12L3 4V10L16 12L3 14V20Z" />
                                        </svg>
                                    </button>
                                </div>
                            </form>
                        @endauth
                        @forelse($berita->komentar()->latest()->get() as $komentar)
                            <div class="comment-card" id="komentar-{{ $komentar->id }}">
                                <div class="comment-info">
                                    <strong>
                                        @if($komentar->user)
                                            {{ $komentar->user->name }}
                                        @else
                                            Pengguna
                                        @endif
                                    </strong>
                                    <span>
                                        {{ $komentar->created_at->format('d M Y • H:i') }}
                                    </span>
                                </div>
                                <div class="comment-text">
                                    {{ $komentar->komentar }}
                                </div>
                            </div>
                        @empty
                            <div class="empty-comment">
                                <div class="empty-icon">
                                    <svg viewBox="0 0 24 24">
                                        <path
                                            d="M7 18L4 21V6C4 4.9 4.9 4 6 4H18C19.1 4 20 4.9 20 6V16C20 17.1 19.1 18 18 18H7Z" />
                                        <path d="M8 10H8.01" />
                                        <path d="M12 10H12.01" />
                                        <path d="M16 10H16.01" />
                                    </svg>
                                </div>
                                <p>Tidak Ada Komentar</p>
                            </div>
                        @endforelse
                    </section>
                </article>

                {{-- SIDEBAR --}}
                <aside class="news-sidebar">
                    <h3>Berita Lainnya</h3>

                    @forelse($relatedNews as $news)
                        <a href="{{ route('berita.show', $news->custom_slug ?? $news->slug) }}" class="sidebar-news-card">
                            <img src="{{ asset('storage/' . $news->thumbnail) }}" alt="{{ $news->judul }}">
                            <div class="sidebar-news-content">
                                <h4>{{ Str::limit($news->judul, 55) }}</h4>
                                <span>
                                    OrangBaik
                                </span>
                                <span>
                                    {{ $news->created_at->translatedFormat('d F Y') }}
                                </span>
                            </div>
                        </a>
                    @empty
                        <p class="empty-news">
                            Belum ada berita terkait.
                        </p>
                    @endforelse
                </aside>
            </div>
        </div>
        <div class="gallery-modal" id="galleryModal">
            <span class="gallery-close">&times;</span>
            <button class="gallery-prev">&#10094;</button>
            <img id="galleryImage">
            <button class="gallery-next">&#10095;</button>
        </div>
    </main>
    @include('components.footer')

    <script>
        (function () {
            var topbar = document.getElementById('newsTopbar');
            var hero = document.getElementById('newsHero');
            var back = document.getElementById('newsBack');
            var fallback = @json(\Illuminate\Support\Facades\Route::has('berita.index') ? route('berita.index') : url('/'));

            if (back) {
                back.addEventListener('click', function () {
                    if (window.history.length > 1) {
                        window.history.back();
                    } else {
                        window.location.href = fallback;
                    }
                });
            }

            if (!topbar) return;

            function sync() {
                var solid = !hero || window.scrollY > hero.offsetHeight - 56;
                topbar.classList.toggle('is-solid', solid);
            }

            window.addEventListener('scroll', sync, { passive: true });
            window.addEventListener('resize', sync);
            sync();
        })();
    </script>
    <script src="{{ asset('js/detail-berita.js') }}"></script>
</body>

</html>
