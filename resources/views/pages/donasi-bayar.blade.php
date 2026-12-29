<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Donasi - {{ $campaign->judul }} - OrangBaik.id</title>

    @include('components.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ filemtime(public_path('css/global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/donasi-bayar.css') }}?v=17">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body>

@include('components.mobile-splash')

{{-- TOPBAR: sama seperti topbar mobile halaman show (tombol kembali + judul) --}}
<header class="payment-topbar" id="paymentTopbar">
    <div class="container payment-topbar-inner">
        <button class="payment-topbar-back" type="button" id="backButton" aria-label="Kembali">
            <i class="bi bi-chevron-left" aria-hidden="true"></i>
        </button>

        <div class="payment-topbar-text">
            <h1 class="payment-topbar-title">{{ $campaign->judul }}</h1>
        </div>
    </div>
</header>

<main class="payment-page">
    <div class="container">

        {{-- FORM DONASI --}}
        <form class="payment-layout" id="donasiForm" novalidate>
            @csrf
            @if (!empty($referralCode))
                <input type="hidden" name="ref" value="{{ $referralCode }}">
            @endif

            {{-- LEFT COLUMN --}}
            <div class="payment-left">

                {{-- CAMPAIGN SUMMARY --}}
                <article class="campaign-mini-card">
                    <div class="campaign-mini-head">
                        <img src="{{ asset('storage/' . $campaign->thumbnail) }}" alt="{{ $campaign->judul }}">
                        <div class="campaign-mini-body">
                            <h2>{{ $campaign->judul }}</h2>
                            <p>
                                <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
                                {{ $campaign->penggalangDana->nama_penggalang ?? 'Penggalang Dana' }}
                            </p>
                        </div>
                    </div>

                    <div class="campaign-mini-stats">
                        <div class="mini-amount">
                            <strong>Rp {{ number_format($totalTerkumpul, 0, ',', '.') }}</strong>
                            <span>terkumpul dari Rp {{ $campaign->target_donasi ? number_format($campaign->target_donasi, 0, ',', '.') : '∞' }}</span>
                        </div>

                        <div class="mini-progress">
                            <div style="width: {{ $campaign->target_donasi > 0 ? min(($totalTerkumpul / $campaign->target_donasi) * 100, 100) : 0 }}%;"></div>
                        </div>

                        <div class="mini-meta">
                            <span><i class="bi bi-people" aria-hidden="true"></i> {{ $jumlahDonatur }} Donatur</span>
                            <span><i class="bi bi-calendar-event" aria-hidden="true"></i> {{ $campaign->tanggal_berakhir ? $campaign->tanggal_berakhir->format('d M Y') : 'Tanpa batas waktu' }}</span>
                        </div>
                    </div>
                </article>

                {{-- LANGKAH 1–4: satu kartu alur --}}
                <div class="payment-steps">

                {{-- 1. NOMINAL --}}
                <section class="pay-step">
                    <div class="section-heading">
                        <span class="section-number">1</span>
                        <h2>Pilih Nominal Donasi</h2>
                    </div>

                    @php
                        $selectablePackages = $campaign->selectablePackages();
                    @endphp

                    @if ($selectablePackages->isNotEmpty())
                        <input type="hidden" name="campaign_package_id" id="campaign_package_id" value="{{ old('campaign_package_id', $selectablePackages->first()->id) }}">

                        <div class="package-list" role="radiogroup" aria-label="Pilih package donasi">
                            @foreach ($selectablePackages as $index => $package)
                                <label class="package-card">
                                    <input
                                        type="radio"
                                        name="nominal"
                                        value="{{ $package->nominal }}"
                                        data-package-id="{{ $package->id }}"
                                        {{ (int) old('campaign_package_id', $selectablePackages->first()->id) === $package->id ? 'checked' : '' }}
                                    >
                                    <span class="package-card-body">
                                        @if ($package->gambar)
                                            <img class="package-card-image" src="{{ asset('storage/' . $package->gambar) }}" alt="" loading="lazy">
                                        @else
                                            <span class="package-card-emoji" aria-hidden="true">{{ $package->emoji }}</span>
                                        @endif
                                        <span class="package-card-text">
                                            <strong>{{ $package->judul ?: 'Package' }}</strong>
                                            @if ($package->deskripsi)
                                                <small>{{ \Illuminate\Support\Str::limit($package->deskripsi, 90) }}</small>
                                            @endif
                                        </span>
                                        <span class="package-card-price-wrap">
                                            <strong class="package-card-price">Rp {{ number_format($package->nominal, 0, ',', '.') }}</strong>
                                            <small class="package-card-select"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> Pilih paket</small>
                                        </span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    @else
                        <div class="amount-grid" role="radiogroup" aria-label="Pilih nominal donasi">
                            @foreach ([10000, 25000, 50000, 100000] as $i => $preset)
                                <label class="amount-chip">
                                    <input type="radio" name="nominal" value="{{ $preset }}" {{ $i === 0 ? 'checked' : '' }}>
                                    <span>Rp{{ number_format($preset, 0, ',', '.') }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif

                    @if ($campaign->enable_quantity && $selectablePackages->isNotEmpty())
                        <div class="package-quantity-control" id="packageQuantityControl">
                            <div>
                                <strong>Jumlah package</strong>
                                <small>Atur jumlah paket yang ingin didonasikan</small>
                            </div>
                            <div class="quantity-stepper">
                                <button type="button" id="quantityMinus" aria-label="Kurangi jumlah"><i class="bi bi-dash"></i></button>
                                <input type="number" name="package_quantity" id="package_quantity"
                                    min="1" max="99" step="1"
                                    value="{{ old('package_quantity', $campaign->default_quantity ?: 1) }}"
                                    inputmode="numeric" aria-label="Jumlah package">
                                <button type="button" id="quantityPlus" aria-label="Tambah jumlah"><i class="bi bi-plus"></i></button>
                            </div>
                        </div>
                        <div id="error-package_quantity" class="error-text" role="alert" style="display:none;"></div>
                    @endif

                    @if ($campaign->enable_nama_pekurban && $selectablePackages->isNotEmpty())
                        <div class="package-pekurban-fields" id="pekurbanFieldGroup">
                            <strong>Nama Pekurban <span>(opsional)</span></strong>
                            <div id="pekurbanFields">
                                <label class="package-pekurban-field">
                                    <span>Nama Pekurban 1</span>
                                    <input type="text" name="nama_pekurban[0]" maxlength="100"
                                        value="{{ old('nama_pekurban.0') }}" autocomplete="off">
                                </label>
                            </div>
                            <div id="error-nama_pekurban" class="error-text" role="alert" style="display:none;"></div>
                        </div>
                    @endif

                    @if ($campaign->enable_custom_nominal && $selectablePackages->isEmpty())
                    <label class="custom-amount-label" for="nominal_lainnya">
                        <i class="bi bi-pencil-square" aria-hidden="true"></i> Atau masukkan nominal lainnya
                    </label>
                    <div class="custom-input-wrap">
                        <span aria-hidden="true">Rp</span>
                        <input
                            type="text"
                            inputmode="numeric"
                            autocomplete="off"
                            name="nominal_lainnya"
                            id="nominal_lainnya"
                            placeholder="0"
                            data-min="{{ $campaign->minimal_donasi ?? 1000 }}"
                            value="{{ old('nominal_lainnya') }}"
                            aria-label="Nominal donasi lainnya"
                        >
                    </div>
                    <p class="custom-amount-hint">Minimal donasi sebesar Rp {{ number_format($campaign->minimal_donasi ?? 1000, 0, ',', '.') }}</p>
                    @endif
                    <div id="error-nominal" class="error-text" role="alert" style="display:none;"></div>
                    <div id="error-campaign_package_id" class="error-text" role="alert" style="display:none;"></div>
                </section>

                {{-- 2. METODE PEMBAYARAN --}}
                <section class="pay-step">
                    <div class="section-heading">
                        <span class="section-number">2</span>
                        <h2>Pilih Metode Pembayaran</h2>
                    </div>
                    <div id="error-payment_channel_id" class="error-text" role="alert" style="display:none;"></div>

                    @if(isset($paymentChannels))
                        @php
                            // Empat kategori; QRIS dipisahkan dari e-wallet meski sama-sama instant.
                            $groupOrder = ['QRIS', 'E-Wallet', 'Virtual Account', 'Transfer Manual'];

                            $channelsByGroup = $paymentChannels->groupBy(function ($item) {
                                if ($item->payment_type === 'transfer') return 'Transfer Manual';
                                if ($item->payment_type === 'va') return 'Virtual Account';
                                return strtolower($item->channel_code) === 'qris' ? 'QRIS' : 'E-Wallet';
                            });
                            // Render empat section secara konsisten, termasuk saat suatu kategori belum aktif.
                            $grouped = collect($groupOrder)->mapWithKeys(fn ($name) => [
                                $name => $channelsByGroup->get($name, collect()),
                            ]);
                            $firstAvailableChannelId = $paymentChannels->first()?->id;
                            $firstNonEmptyGroup = $grouped->search(fn ($channels) => $channels->isNotEmpty());

                            $groupIcons = [
                                'QRIS' => 'bi-qr-code',
                                'E-Wallet' => 'bi-wallet2',
                                'Virtual Account' => 'bi-bank2',
                                'Transfer Manual' => 'bi-bank',
                            ];

                            // Pencocokan logo berdasarkan nama channel (aset di public/images/payment-logos).
                            // CATATAN LISENSI: SVG paket "idn-finlogos" berlisensi CC BY-NC 4.0 —
                            // untuk produksi sebaiknya diganti aset resmi dari tiap penyedia.
                            $logoMap = [
                                'gopay' => 'gopay',
                                'ovo' => 'ovo',
                                'danamon' => 'danamon',
                                'dana' => 'dana',
                                'shopeepay' => 'shopee-pay',
                                'shopee pay' => 'shopee-pay',
                                'linkaja' => 'linkaja',
                                'link aja' => 'linkaja',
                                'astrapay' => 'astra-pay',
                                'astra pay' => 'astra-pay',
                                'doku' => 'doku',
                                'bca' => 'bca',
                                'mandiri' => 'mandiri',
                                'bni' => 'bni',
                                'bri' => 'bri',
                                'permata' => 'permata',
                                'cimb' => 'cimb-niaga',
                                'bsi' => 'bsi',
                                'btn' => 'btn',
                                'jago' => 'jago',
                                'jenius' => 'jenius',
                                'seabank' => 'seabank',
                                'qris' => 'qris',
                                'midtrans' => 'midtrans',
                                'xendit' => 'xendit',
                                'flip' => 'flip',
                            ];

                            $findLogoSlug = function (string $channelName) use ($logoMap) {
                                $name = strtolower($channelName);
                                foreach ($logoMap as $keyword => $slug) {
                                    if (str_contains($name, $keyword)) {
                                        return $slug;
                                    }
                                }
                                return null;
                            };
                        @endphp

                        {{-- Tiap kategori = accordion native <details>; hanya satu terbuka (diatur JS). --}}
                        <div class="channel-groups-wrapper">
                            @foreach ($grouped as $groupName => $groupChannels)
                                <details class="channel-group" {{ $loop->index === $firstNonEmptyGroup ? 'open' : '' }}>
                                    <summary class="group-heading">
                                        <span class="group-heading-icon">
                                            <i class="bi {{ $groupIcons[$groupName] ?? 'bi-credit-card-2-front' }}" aria-hidden="true"></i>
                                        </span>
                                        <span class="group-heading-text">{{ $groupName }}</span>
                                        <span class="group-heading-selected" data-group-selected></span>
                                        <i class="bi bi-chevron-down group-heading-chevron" aria-hidden="true"></i>
                                    </summary>

                                    <div class="channel-row-list">
                                        @forelse ($groupChannels as $channel)
                                            @php
                                                $rowIcon = match ($channel->payment_type) {
                                                    'instant' => 'bi-lightning-charge-fill',
                                                    'va' => 'bi-bank2',
                                                    default => 'bi-building',
                                                };
                                                $logoSlug = $findLogoSlug($channel->name);
                                            @endphp
                                            <label class="channel-row">
                                                <input type="radio" name="payment_channel_id" value="{{ $channel->id }}" data-name="{{ $channel->name }}" {{ $channel->id === $firstAvailableChannelId ? 'checked' : '' }}>
                                                <span class="channel-row-icon">
                                                    @if ($logoSlug)
                                                        <img src="{{ asset('images/payment-logos/' . $logoSlug . '.svg') }}" alt="" loading="lazy">
                                                    @else
                                                        <i class="bi {{ $rowIcon }}" aria-hidden="true"></i>
                                                    @endif
                                                </span>
                                                <span class="channel-row-info">
                                                    <strong>{{ $channel->name }}</strong>
                                                    <small>{{ $channel->payment_type_label }}</small>
                                                </span>
                                                <span class="channel-row-mark" aria-hidden="true"></span>
                                            </label>
                                        @empty
                                            <p class="channel-empty-text">Metode pembayaran dalam kategori ini belum tersedia.</p>
                                        @endforelse
                                    </div>
                                </details>
                            @endforeach
                        </div>
                    @else
                        <p class="channel-empty-text">Metode pembayaran belum tersedia saat ini.</p>
                    @endif
                </section>

                {{-- 3. DATA DONATUR --}}
                <section class="pay-step">
                    <div class="section-heading">
                        <span class="section-number">3</span>
                        <h2>Data Donatur</h2>
                    </div>
                    <p class="donor-title">
                        @if(auth()->check())
                            <span>Berdonasi sebagai <strong id="donorNameDisplay">{{ auth()->user()->name }}</strong></span>
                        @else
                            <span>Lengkapi data di bawah ini atau <a href="{{ route('login') }}">Masuk Akun</a></span>
                        @endif
                    </p>

                    <div class="donor-input-group">
                        <div>
                            <label for="sapaan" class="field-label">Sapaan</label>
                            <select class="field-input" name="sapaan" id="sapaan" required>
                                @foreach (['Kak', 'Pak', 'Bu'] as $sapaan)
                                    <option value="{{ $sapaan }}" @selected(old('sapaan', 'Kak') === $sapaan)>{{ $sapaan }}</option>
                                @endforeach
                            </select>
                            <div id="error-sapaan" class="error-text" role="alert" style="display:none;"></div>
                        </div>
                        <div class="donor-name-field">
                            <label for="nama_donatur" class="field-label">Nama Donatur</label>
                            <input
                                class="field-input"
                                type="text"
                                name="nama_donatur"
                                id="nama_donatur"
                                autocomplete="name"
                                placeholder="Masukkan Nama Pekurban / Donatur"
                                value="{{ old('nama_donatur', auth()->check() ? auth()->user()->name : '') }}"
                            >
                            <div id="error-nama_donatur" class="error-text" role="alert" style="display:none;"></div>
                        </div>

                        <div>
                            <label for="no_hp" class="field-label">Nomor WhatsApp / HP <span class="required-mark" aria-hidden="true">*</span></label>
                            <input
                                class="field-input"
                                type="tel"
                                inputmode="tel"
                                name="no_hp"
                                id="no_hp"
                                autocomplete="tel"
                                placeholder="Contoh: 081234567890"
                                value="{{ old('no_hp', auth()->check() ? auth()->user()->nomor : '') }}"
                                required
                            >
                            <div id="error-no_hp" class="error-text" role="alert" style="display:none;"></div>
                        </div>
                    </div>

                    <p class="input-note">
                        <i class="bi bi-info-circle" aria-hidden="true"></i>
                        <span>Nomor WhatsApp digunakan untuk mengirimkan konfirmasi dan kuitansi donasi.</span>
                    </p>

                    <label class="switch-row">
                        <span>Sembunyikan nama saya di daftar donatur (Hamba Allah)</span>
                        <input type="checkbox" name="anonymous_donor" id="anonymous_donor" {{ old('anonymous_donor') ? 'checked' : '' }}>
                        <i aria-hidden="true"></i>
                    </label>
                </section>

                {{-- 4. PESAN & DOA --}}
                <section class="pay-step">
                    <div class="section-heading">
                        <span class="section-number">4</span>
                        <h2>Pesan &amp; Doa Kebaikan (Opsional)</h2>
                    </div>

                    <div class="textarea-wrap">
                        <textarea
                            name="pesan"
                            id="pesan"
                            maxlength="255"
                            aria-label="Pesan dan doa kebaikan"
                            placeholder="Tuliskan doa atau dukungan hangat Anda untuk penerima manfaat atau penggalang dana."
                        >{{ old('pesan') }}</textarea>
                        <span id="charCount" aria-hidden="true">0/255</span>
                    </div>
                    <div id="error-pesan" class="error-text" role="alert" style="display:none;"></div>

                    <label class="switch-row">
                        <span>Sembunyikan isi doa dari publik</span>
                        <input type="checkbox" name="anonymous_message" id="anonymous_message" {{ old('anonymous_message') ? 'checked' : '' }}>
                        <i aria-hidden="true"></i>
                    </label>

                    <label class="switch-row">
                        <span>Tampilkan nama sebagai Hamba Allah pada doa</span>
                        <input type="checkbox" name="anonymous_prayer_name" id="anonymous_prayer_name" {{ old('anonymous_prayer_name') ? 'checked' : '' }}>
                        <i aria-hidden="true"></i>
                    </label>
                    <p class="input-note">
                        <i class="bi bi-info-circle" aria-hidden="true"></i>
                        <span>Nama pada daftar donatur dan transaksi tetap mengikuti pilihan privasi donatur. Pengaturan ini hanya mengubah nama yang terlihat pada doa.</span>
                    </p>
                </section>

                </div>

            </div>

            {{-- RIGHT COLUMN (RINGKASAN, sticky di desktop) --}}
            <aside class="payment-right">
                <div class="payment-method-card">
                    <h2>Ringkasan Pembayaran</h2>

                    <div class="payment-summary-list">
                        <div class="summary-row">
                            <span>Nominal Donasi</span>
                            <strong id="summary-nominal">Rp0</strong>
                        </div>
                        <div class="summary-row" id="summary-quantity-row" hidden>
                            <span>Jumlah Package</span>
                            <strong id="summary-quantity">1</strong>
                        </div>
                        <div class="summary-row">
                            <span>Metode Pembayaran</span>
                            <strong id="summary-metode">Belum dipilih</strong>
                        </div>
                    </div>

                    <div class="payment-total">
                        <span>Total Bayar</span>
                        <strong id="total-donasi">Rp0</strong>
                    </div>

                    <button class="pay-button js-pay" type="button" id="payButton">
                        Lanjutkan Donasi
                    </button>
                    <div id="loading-text" role="status" hidden>
                        Memproses transaksi...
                    </div>
                </div>
            </aside>

        </form>
    </div>
</main>

{{-- CTA BAWAH (mobile) --}}
<div class="payment-sticky-cta">
    <div class="payment-cta-info">
        <span class="payment-cta-label">Total Bayar</span>
        <strong class="payment-cta-val" id="cta-total">Rp0</strong>
    </div>
    <button class="btn-pay-mobile js-pay" type="button">
        Donasi Sekarang
    </button>
</div>

<!-- Midtrans Snap — hanya dimuat jika gateway Midtrans aktif -->
@php
    $hasMidtransChannel = $paymentChannels->contains(fn($ch) => $ch->gateway?->code === 'midtrans');
    $midtransGateway = $paymentChannels->first(fn($ch) => $ch->gateway?->code === 'midtrans')?->gateway;
    $midtransClientKey = $hasMidtransChannel ? ($midtransGateway?->getCredentialForMode('client_key', $midtransGateway->activeCredentialMode()) ?? '') : '';
    $isMidtransProd = $hasMidtransChannel
        && (bool) ($midtransGateway?->getConfigValue('is_production', false))
        && app()->environment('production');
@endphp
@if ($hasMidtransChannel && !empty($midtransClientKey))
    <script type="text/javascript"
        src="{{ $isMidtransProd ? 'https://app.midtrans.com/snap/snap.js' : 'https://app.sandbox.midtrans.com/snap/snap.js' }}"
        data-client-key="{{ $midtransClientKey }}"></script>
@endif

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const minimalDonasi = {{ (int) ($campaign->minimal_donasi ?? 1000) }};
        const storeUrl = @json(route('donasi.store', $campaign->getRouteSlug()));
        const statusUrl = {
            sukses: @json(route('donasi.status', 'sukses')),
            pending: @json(route('donasi.status', 'pending')),
            gagal: @json(route('donasi.status', 'gagal')),
        };
        const namaAsli = @json(auth()->check() ? auth()->user()->name : '');

        const topbar = document.getElementById('paymentTopbar');
        const totalEl = document.getElementById('total-donasi');
        const ctaTotalEl = document.getElementById('cta-total');
        const summaryNominalEl = document.getElementById('summary-nominal');
        const summaryMetodeEl = document.getElementById('summary-metode');
        const nominalRadios = document.querySelectorAll('input[name="nominal"]');
        const nominalLainnya = document.getElementById('nominal_lainnya');
        const packageInput = document.getElementById('campaign_package_id');
        const quantityInput = document.getElementById('package_quantity');
        const quantityControl = document.getElementById('packageQuantityControl');
        const quantitySummaryRow = document.getElementById('summary-quantity-row');
        const quantitySummary = document.getElementById('summary-quantity');
        const pekurbanFieldGroup = document.getElementById('pekurbanFieldGroup');
        const pekurbanFields = document.getElementById('pekurbanFields');
        const channelRadios = document.querySelectorAll('input[name="payment_channel_id"]');
        const channelGroups = document.querySelectorAll('.channel-group');
        const charCounter = document.getElementById('charCount');
        const textarea = document.getElementById('pesan');
        const payButtons = document.querySelectorAll('.js-pay');
        const loadingText = document.getElementById('loading-text');

        // ----- Topbar -----
        document.getElementById('backButton').addEventListener('click', function () {
            history.back();
        });

        function updateTopbar() {
            topbar.classList.toggle('is-scrolled', window.scrollY > 4);
        }
        window.addEventListener('scroll', updateTopbar, { passive: true });
        updateTopbar();

        // ----- Nominal & ringkasan -----
        function getRawCustomNominal() {
            return nominalLainnya ? String(nominalLainnya.value || '').replace(/\D/g, '') : '';
        }

        function formatCustomNominal(value) {
            const digits = String(value || '').replace(/\D/g, '');
            return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        }

        function getNominal() {
            const customValue = parseInt(getRawCustomNominal(), 10);
            if (customValue && customValue > 0) return customValue;
            const selectedRadio = document.querySelector('input[name="nominal"]:checked');
            return selectedRadio ? (parseInt(selectedRadio.value, 10) || 0) : 0;
        }

        function getQuantity() {
            const selectedRadio = document.querySelector('input[name="nominal"]:checked');
            if (!quantityInput || !selectedRadio?.dataset.packageId) return 1;
            const value = parseInt(quantityInput.value, 10) || 1;
            return Math.max(1, Math.min(99, value));
        }

        function getTotalNominal() {
            return getNominal() * getQuantity();
        }

        function renderPekurbanFields(packageSelected) {
            if (!pekurbanFields) return;

            if (pekurbanFieldGroup) pekurbanFieldGroup.hidden = !packageSelected;
            if (!packageSelected) return;

            const existingNames = Array.from(pekurbanFields.querySelectorAll('input[name^="nama_pekurban["]'))
                .map(function (input) { return input.value; });
            const count = getQuantity();
            pekurbanFields.replaceChildren();

            for (let index = 0; index < count; index++) {
                const label = document.createElement('label');
                label.className = 'package-pekurban-field';

                const caption = document.createElement('span');
                caption.textContent = 'Nama Pekurban ' + (index + 1);

                const input = document.createElement('input');
                input.type = 'text';
                input.name = 'nama_pekurban[' + index + ']';
                input.maxLength = 100;
                input.autocomplete = 'off';
                input.value = existingNames[index] || '';

                label.append(caption, input);
                pekurbanFields.appendChild(label);
            }
        }

        function updatePackageQuantityUI() {
            const selectedRadio = document.querySelector('input[name="nominal"]:checked');
            const packageSelected = Boolean(selectedRadio?.dataset.packageId);
            if (quantityControl) quantityControl.hidden = !packageSelected;
            if (quantitySummaryRow) quantitySummaryRow.hidden = !packageSelected || !quantityInput;
            if (quantitySummary) quantitySummary.textContent = String(getQuantity());
            renderPekurbanFields(packageSelected);
        }

        if (nominalLainnya) nominalLainnya.value = formatCustomNominal(nominalLainnya.value);
        if (getRawCustomNominal() > 0) nominalRadios.forEach(function (radio) { radio.checked = false; });
        if (quantityInput) quantityInput.value = String(getQuantity());

        function updateTotal() {
            const formatted = 'Rp ' + getTotalNominal().toLocaleString('id-ID');
            totalEl.textContent = formatted;
            ctaTotalEl.textContent = formatted;
            summaryNominalEl.textContent = formatted;
            updatePackageQuantityUI();
        }

        function updateMetodeSummary() {
            const selected = document.querySelector('input[name="payment_channel_id"]:checked');
            summaryMetodeEl.textContent = selected ? (selected.dataset.name || 'Terpilih') : 'Belum dipilih';
        }

        // Tampilkan metode terpilih di judul tiap dropdown, supaya tetap terlihat saat tertutup.
        function updateGroupSelectedLabels() {
            channelGroups.forEach(function (group) {
                const checked = group.querySelector('input[name="payment_channel_id"]:checked');
                const label = group.querySelector('[data-group-selected]');
                if (label) {
                    label.textContent = checked ? checked.dataset.name : '';
                }
            });
        }

        // Accordion: buka satu dropdown, tutup yang lain.
        channelGroups.forEach(function (group) {
            group.addEventListener('toggle', function () {
                if (group.open) {
                    channelGroups.forEach(function (other) {
                        if (other !== group) other.open = false;
                    });
                }
            });
        });

        channelRadios.forEach(function (radio) {
            radio.addEventListener('change', function () {
                updateMetodeSummary();
                updateGroupSelectedLabels();
            });
        });

        // Package aktif hanya selama salah satu package terpilih; nominal lain mengosongkannya.
        // (Backend tetap mengambil nominal dari database berdasarkan package id.)
        function syncPackageId() {
            if (!packageInput) return;
            const checked = document.querySelector('input[name="nominal"]:checked');
            packageInput.value = checked && checked.dataset.packageId ? checked.dataset.packageId : '';
            updatePackageQuantityUI();
        }

        nominalRadios.forEach(function (radio) {
            radio.addEventListener('change', function () {
                if (this.checked && nominalLainnya) nominalLainnya.value = '';
                syncPackageId();
                updateTotal();
            });
        });

        if (quantityInput) {
            const minusButton = document.getElementById('quantityMinus');
            const plusButton = document.getElementById('quantityPlus');

            function setQuantity(value) {
                quantityInput.value = String(Math.max(1, Math.min(99, parseInt(value, 10) || 1)));
                updateTotal();
            }

            minusButton?.addEventListener('click', function () {
                setQuantity(getQuantity() - 1);
            });
            plusButton?.addEventListener('click', function () {
                setQuantity(getQuantity() + 1);
            });
            quantityInput.addEventListener('change', function () {
                setQuantity(this.value);
            });
        }

        nominalLainnya?.addEventListener('input', function () {
            const currentValue = this.value;
            const cursor = this.selectionStart ?? currentValue.length;
            const digitsBeforeCursor = currentValue.slice(0, cursor).replace(/\D/g, '').length;
            const formattedValue = formatCustomNominal(currentValue);
            this.value = formattedValue;

            let nextCursor = 0;
            let countedDigits = 0;
            while (nextCursor < formattedValue.length && countedDigits < digitsBeforeCursor) {
                if (/\d/.test(formattedValue[nextCursor])) countedDigits++;
                nextCursor++;
            }
            this.setSelectionRange(nextCursor, nextCursor);

            if (getNominal() > 0) nominalRadios.forEach(function (r) { r.checked = false; });
            syncPackageId();
            updateTotal();
        });

        function updateCharCount() {
            const count = textarea.value.length;
            charCounter.textContent = count + '/255';
            charCounter.classList.toggle('char-limit-warning', count > 240);
        }
        textarea.addEventListener('input', updateCharCount);

        syncPackageId();
        updateMetodeSummary();
        updateGroupSelectedLabels();
        updateTotal();
        updateCharCount();

        // ----- Anonim (realtime) -----
        const anonymousDonor = document.getElementById('anonymous_donor');
        const anonymousMessage = document.getElementById('anonymous_message');
        const namaDonaturInput = document.getElementById('nama_donatur');
        const donorNameDisplay = document.getElementById('donorNameDisplay');
        const labelAnonim = 'Hamba Allah';

        // Nama yang sedang diketik/dimiliki donatur, supaya tidak hilang saat switch dibolak-balik.
        let namaTersimpan = namaDonaturInput ? namaDonaturInput.value : '';

        function isAnonim() {
            return anonymousDonor.checked;
        }

        namaDonaturInput.addEventListener('input', function () {
            if (!isAnonim()) {
                namaTersimpan = this.value;
                if (donorNameDisplay) donorNameDisplay.textContent = this.value || namaAsli || 'Donatur';
            }
        });

        function updateAnonim() {
            if (isAnonim()) {
                if (namaDonaturInput.value !== labelAnonim) {
                    namaTersimpan = namaDonaturInput.value;
                }
                namaDonaturInput.value = labelAnonim;
                if (donorNameDisplay) donorNameDisplay.textContent = labelAnonim;
            } else {
                namaDonaturInput.value = namaTersimpan || namaAsli;
                if (donorNameDisplay) donorNameDisplay.textContent = namaAsli || 'Donatur';
            }
        }

        anonymousDonor.addEventListener('change', updateAnonim);

        // ----- Hapus error inline saat mengetik -----
        document.querySelectorAll('#nama_donatur, #no_hp, #pesan, #nominal_lainnya').forEach(function (el) {
            el.addEventListener('input', function () {
                const errorEl = document.getElementById('error-' + this.id);
                if (errorEl) {
                    errorEl.style.display = 'none';
                    errorEl.textContent = '';
                }
            });
        });
        pekurbanFields?.addEventListener('input', function () {
            const errorEl = document.getElementById('error-nama_pekurban');
            if (errorEl) {
                errorEl.style.display = 'none';
                errorEl.textContent = '';
            }
        });

        function showError(field, message) {
            const errorEl = document.getElementById('error-' + field);
            if (!errorEl) return;
            errorEl.textContent = message;
            errorEl.style.display = 'block';
        }

        function validateNominal(nominal) {
            const errorEl = document.getElementById('error-nominal');
            if (nominal < minimalDonasi) {
                showError('nominal', 'Minimal donasi Rp ' + minimalDonasi.toLocaleString('id-ID'));
                errorEl.scrollIntoView({ block: 'center', behavior: 'smooth' });
                return false;
            }
            errorEl.style.display = 'none';
            return true;
        }

        // ----- Tombol bayar (desktop & CTA mobile berbagi satu logika) -----
        payButtons.forEach(function (btn) {
            btn.dataset.label = btn.textContent.trim();
        });

        function setLoading(isLoading) {
            payButtons.forEach(function (btn) {
                btn.disabled = isLoading;
                btn.textContent = isLoading ? 'Memproses...' : btn.dataset.label;
            });
            loadingText.hidden = !isLoading;
        }

        async function submitDonasi() {
            document.querySelectorAll('.error-text').forEach(function (el) {
                el.style.display = 'none';
                el.textContent = '';
            });

            if (!validateNominal(getTotalNominal())) return;

            const noHpInput = document.getElementById('no_hp');
            if (!anonymousDonor.checked && !namaDonaturInput.value.trim()) {
                showError('nama_donatur', 'Nama donatur wajib diisi. Pilih anonim jika ingin menyembunyikan nama.');
                namaDonaturInput.focus();
                return;
            }

            if (!noHpInput.value.trim()) {
                showError('no_hp', 'Nomor WhatsApp / HP wajib diisi.');
                noHpInput.focus();
                return;
            }

            const form = document.getElementById('donasiForm');
            // FormData mengirim angka murni tanpa titik agar validasi backend tetap numerik.
            const formattedCustomValue = nominalLainnya?.value;
            if (nominalLainnya) nominalLainnya.value = getRawCustomNominal();
            const formData = new FormData(form);
            if (nominalLainnya) nominalLainnya.value = formattedCustomValue;

            setLoading(true);

            try {
                const response = await fetch(storeUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                        'Accept': 'application/json',
                    },
                    body: formData
                });

                const result = await response.json().catch(() => null);

                if (!response.ok) {
                    if (result?.errors) {
                        let firstField = null;
                        for (const [field, messages] of Object.entries(result.errors)) {
                            const displayField = field.startsWith('nama_pekurban.') ? 'nama_pekurban' : field;
                            showError(displayField, messages[0]);
                            if (!firstField) firstField = displayField;
                        }
                        const firstEl = firstField && document.getElementById('error-' + firstField);
                        if (firstEl) firstEl.scrollIntoView({ block: 'center', behavior: 'smooth' });
                    } else {
                        alert(result?.message || (response.status >= 500
                            ? 'Maaf, permintaanmu belum dapat diproses. Silakan coba beberapa saat lagi.'
                            : 'Permintaan belum dapat diproses. Silakan periksa kembali data dan coba lagi.'));
                    }
                    setLoading(false);
                    return;
                }

                if (!result || typeof result !== 'object') {
                    alert('Respons pembayaran belum dapat dibaca. Silakan coba kembali.');
                    setLoading(false);
                    return;
                }

                if (result.redirect_url) {
                    window.location.href = result.redirect_url;
                    return;
                }

                if (result.snap_token && typeof snap !== 'undefined') {
                    snap.pay(result.snap_token, {
                        onSuccess: function () {
                            window.location.href = statusUrl.sukses;
                        },
                        onPending: function () {
                            const url = new URL(statusUrl.pending, window.location.origin);
                            url.searchParams.set('pembayaran', result.pembayaran_id);
                            url.searchParams.set('token', result.payment_token);
                            window.location.href = url.toString();
                        },
                        onError: function () {
                            window.location.href = statusUrl.gagal;
                        },
                        onClose: function () {
                            setLoading(false);
                            alert('Anda menutup popup pembayaran.');
                        }
                    });
                } else {
                    // snap_token hadir tapi snap.js belum dimuat, atau response tidak terduga
                    console.error('Unexpected payment response:', result);
                    alert('Terjadi kesalahan dalam memproses pembayaran. Silakan refresh halaman dan coba lagi.');
                    setLoading(false);
                }
            } catch (error) {
                console.error('Error:', error);
                alert('Terjadi kesalahan koneksi. Silakan coba lagi.');
                setLoading(false);
            }
        }

        payButtons.forEach(function (btn) {
            btn.addEventListener('click', submitDonasi);
        });
    });
</script>

</body>
</html>
