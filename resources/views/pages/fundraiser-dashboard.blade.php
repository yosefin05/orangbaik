@extends('layouts.app')

@section('content')
<style>
    .fb-dashboard { color: #172b4d; }
    .fb-hero { background: linear-gradient(135deg, #123b63, #176b70); color: #fff; border-radius: 22px; padding: 30px; }
    .fb-stat { height: 100%; border: 1px solid #e8edf3; border-radius: 18px; background: #fff; padding: 20px; box-shadow: 0 8px 24px rgba(20, 42, 68, .05); }
    .fb-stat-label { color: #64748b; font-size: .88rem; }
    .fb-stat-value { color: #142b46; font-size: clamp(1.35rem, 3vw, 1.9rem); font-weight: 800; overflow-wrap: anywhere; }
    .fb-card { border: 1px solid #e8edf3; border-radius: 20px; background: #fff; overflow: hidden; box-shadow: 0 8px 24px rgba(20, 42, 68, .05); }
    .fb-campaign-image { width: 100%; height: 150px; object-fit: cover; background: #f1f5f9; }
    .fb-link { display: block; overflow-wrap: anywhere; border: 1px dashed #cbd5e1; background: #f8fafc; border-radius: 10px; padding: 10px 12px; color: #245b78; font-size: .86rem; text-decoration: none; }
    .fb-muted { color: #64748b; }
    .fb-pill { display: inline-flex; align-items: center; border-radius: 999px; background: #e8f7ef; color: #167344; padding: 5px 10px; font-size: .78rem; font-weight: 700; }
    .fb-action { border-radius: 10px; font-weight: 650; }
    @media (max-width: 575.98px) { .fb-hero { padding: 22px; } .fb-campaign-image { height: 180px; } }
</style>

<main class="container py-4 py-lg-5 fb-dashboard">
    <section class="fb-hero mb-4 mb-lg-5">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <div class="small text-white-50 mb-2">RUANG FUNDRAISER</div>
                <h1 class="h2 fw-bold mb-2">Dashboard Fundraiser</h1>
                <p class="mb-0 text-white-50">Pantau campaign yang kamu dukung dan performa donasi dari tautan referral-mu.</p>
            </div>
            <div class="text-md-end">
                <div class="small text-white-50">Campaign aktif diikuti</div>
                <div class="display-5 fw-bold">{{ $totalCampaign }}</div>
            </div>
        </div>
    </section>

    <section class="row g-3 mb-4 mb-lg-5">
        <div class="col-12 col-md-6 col-xl-4">
            <div class="fb-stat">
                <div class="fb-stat-label mb-2">Transaksi donasi berhasil</div>
                <div class="fb-stat-value">{{ number_format($totalDonatur, 0, ',', '.') }}</div>
                <div class="small fb-muted mt-1">Transaksi berstatus settlement</div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-4">
            <div class="fb-stat">
                <div class="fb-stat-label mb-2">Total donasi terkumpul</div>
                <div class="fb-stat-value">Rp {{ number_format($totalDonasi, 0, ',', '.') }}</div>
                <div class="small fb-muted mt-1">Dihitung dari donasi berhasil</div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-4">
            <div class="fb-stat">
                <div class="fb-stat-label mb-2">Campaign yang diikuti</div>
                <div class="fb-stat-value">{{ number_format($totalCampaign, 0, ',', '.') }}</div>
                <div class="small fb-muted mt-1">Fundraiser dengan status aktif</div>
            </div>
        </div>
    </section>

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-end gap-2 mb-3">
        <div>
            <h2 class="h4 fw-bold mb-1">Fundraiser Aktif</h2>
            <p class="fb-muted mb-0">Kelola tautan referral dan lihat hasil donasi per campaign.</p>
        </div>
        <span class="fb-pill">{{ $fundraisers->count() }} campaign</span>
    </div>

    @if (session('success'))
        <div class="alert alert-success rounded-3">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger rounded-3">{{ session('error') }}</div>
    @endif

    @forelse($fundraisers as $fundraiser)
        @php
            $campaign = $fundraiser->campaign;
            $referralUrl = $fundraiser->referral_url;
            $shortUrl = $fundraiser->short_referral_url;
            $settledTotal = $fundraiser->donasis->sum('nominal');
        @endphp
        <article class="fb-card mb-3 mb-lg-4">
            <div class="row g-0">
                <div class="col-12 col-md-4 col-lg-3">
                    @if ($campaign?->thumbnail)
                        <img class="fb-campaign-image h-100" src="{{ asset('storage/' . $campaign->thumbnail) }}" alt="{{ $campaign->judul ?? 'Campaign' }}">
                    @else
                        <div class="fb-campaign-image h-100 d-flex align-items-center justify-content-center text-secondary">
                            <span class="fw-semibold">OrangBaik.id</span>
                        </div>
                    @endif
                </div>
                <div class="col-12 col-md-8 col-lg-9">
                    <div class="p-3 p-lg-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <span class="fb-pill">● Aktif</span>
                            <span class="small fb-muted">Bergabung {{ optional($fundraiser->created_at)->format('d M Y') }}</span>
                        </div>
                        <h3 class="h5 fw-bold mb-2">{{ $campaign?->judul ?? 'Campaign tidak tersedia' }}</h3>
                        <div class="row g-3 mb-3">
                            <div class="col-6 col-lg-4">
                                <div class="small fb-muted">Donasi berhasil</div>
                                <div class="fw-bold">{{ number_format($fundraiser->donasis->count(), 0, ',', '.') }} transaksi</div>
                            </div>
                            <div class="col-6 col-lg-4">
                                <div class="small fb-muted">Total donasi</div>
                                <div class="fw-bold text-success">Rp {{ number_format($settledTotal, 0, ',', '.') }}</div>
                            </div>
                            <div class="col-12 col-lg-4">
                                <div class="small fb-muted">Kode referral</div>
                                <div class="fw-bold">{{ $fundraiser->referral_code }}</div>
                            </div>
                        </div>

                        <div class="mb-2">
                            <label class="small fw-semibold mb-1">Link referral utama</label>
                            <a class="fb-link" href="{{ $referralUrl }}" target="_blank" rel="noopener">{{ $referralUrl }}</a>
                            <button type="button" class="btn btn-outline-primary btn-sm fb-action mt-2" data-copy-link="{{ $referralUrl }}">Salin link utama</button>
                        </div>

                        @if ($shortUrl)
                            <div class="mt-3">
                                <label class="small fw-semibold mb-1">Link pendek</label>
                                <a class="fb-link" href="{{ $shortUrl }}" target="_blank" rel="noopener">{{ $shortUrl }}</a>
                                <button type="button" class="btn btn-outline-primary btn-sm fb-action mt-2" data-copy-link="{{ $shortUrl }}">Salin link pendek</button>
                            </div>
                        @else
                            <div class="mt-3 small fb-muted">Belum ada alias pendek untuk campaign ini.</div>
                        @endif

                        @if ($campaign)
                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <a href="{{ $campaign->public_url }}" class="btn btn-light border btn-sm fb-action">Lihat campaign</a>
                                <form method="POST" action="{{ route('fundraiser.destroy', $campaign->getRouteSlug()) }}" onsubmit="return confirm('Yakin ingin berhenti menjadi fundraiser untuk campaign ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger btn-sm fb-action">Berhenti jadi fundraiser</button>
                                </form>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </article>
    @empty
        <div class="fb-card text-center p-4 p-lg-5">
            <div class="display-6 mb-3">🤝</div>
            <h3 class="h5 fw-bold">Belum ada fundraiser aktif</h3>
            <p class="fb-muted mb-0">Saat kamu bergabung sebagai fundraiser di sebuah campaign, ringkasan dan tautan referral akan tampil di halaman ini.</p>
        </div>
    @endforelse
</main>

<script>
document.addEventListener('click', async function (event) {
    const button = event.target.closest('[data-copy-link]');
    if (!button) return;

    const value = button.getAttribute('data-copy-link');
    const originalText = button.textContent;

    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(value);
        } else {
            const input = document.createElement('textarea');
            input.value = value;
            input.style.position = 'fixed';
            input.style.opacity = '0';
            document.body.appendChild(input);
            input.select();
            document.execCommand('copy');
            input.remove();
        }

        button.textContent = 'Link tersalin ✓';
        setTimeout(() => button.textContent = originalText, 1800);
    } catch (error) {
        window.prompt('Salin tautan ini:', value);
    }
});
</script>
@endsection
