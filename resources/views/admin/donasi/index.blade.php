@extends('layouts.admin')

@section('page-title', 'Kelola Donasi')

@section('content')

@push('styles')
<style>
.wa-overview{margin-top:1.25rem;padding:1.15rem 1.25rem;background:#fff;border:1px solid #e5eaf2;border-radius:16px;box-shadow:0 4px 18px rgba(18,38,63,.04)}
.wa-overview-heading{display:flex;align-items:center;justify-content:space-between;gap:1rem;margin-bottom:1rem}
.wa-overview-heading h2{margin:0;color:#172b4d;font-size:1rem;font-weight:750}
.wa-overview-heading p{margin:.2rem 0 0;color:#748198;font-size:.82rem}
.wa-overview-note{color:#748198;font-size:.74rem;white-space:nowrap}
.wa-summary-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:.65rem}
.wa-summary-card{display:flex;align-items:center;gap:.7rem;min-width:0;padding:.8rem;border:1px solid #edf0f5;border-radius:12px;background:#fbfcfe}
.wa-summary-icon{display:grid;place-items:center;flex:0 0 34px;width:34px;height:34px;border-radius:10px;font-size:1rem}
.wa-summary-copy{display:flex;flex-direction:column;min-width:0;line-height:1.25}
.wa-summary-copy small{color:#748198;font-size:.72rem;white-space:nowrap}
.wa-summary-copy strong{margin-top:.18rem;color:#172b4d;font-size:1.12rem;font-variant-numeric:tabular-nums}
.wa-tone-blue{background:#eaf2ff;color:#2863b4}.wa-tone-cyan{background:#e6f8fb;color:#0e8497}.wa-tone-green{background:#e9f8ef;color:#16834b}.wa-tone-purple{background:#f2edff;color:#7650bb}.wa-tone-red{background:#fff0ef;color:#c43d35}.wa-tone-muted{background:#eef1f5;color:#697586}
.donasi-table{width:100%;min-width:0;table-layout:fixed}
.donasi-table th,.donasi-table td{padding:.72rem .62rem;vertical-align:top;overflow-wrap:anywhere}
.donasi-table th:nth-child(1){width:3.5%}.donasi-table th:nth-child(2){width:17%}.donasi-table th:nth-child(3){width:16%}.donasi-table th:nth-child(4){width:12%}.donasi-table th:nth-child(5){width:14%}.donasi-table th:nth-child(6){width:14%}.donasi-table th:nth-child(7){width:10%}.donasi-table th:nth-child(8){width:13.5%}
.donasi-table .donasi-primary-cell a{display:inline-block;line-height:1.4}
.donasi-table .donasi-payment-cell strong{white-space:nowrap}
.donasi-table .action-group{display:flex;flex-wrap:wrap;gap:.35rem .55rem;justify-content:center}
.donasi-table .action-link{font-size:.78rem;white-space:nowrap}
.donasi-table .settlement-cell{font-size:.8rem}
@media(max-width:1200px){.wa-summary-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.donasi-table th,.donasi-table td{padding:.6rem .45rem;font-size:.78rem}.donasi-table .badge{white-space:normal}}
@media(max-width:760px){.wa-overview{padding:.9rem}.wa-overview-heading{align-items:flex-start;flex-direction:column}.wa-summary-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.donasi-table{table-layout:auto;min-width:920px}.table-wrapper{overflow-x:auto}.donasi-table th,.donasi-table td{font-size:.8rem}}
</style>
@endpush



    {{-- ========================================================== --}}
    {{-- STATISTIK --}}
    {{-- ========================================================== --}}
    <section class="donasi-stats-grid">

    <div class="donasi-stat-card">
        <div class="donasi-stat-icon icon-blue">
            <i class="bi bi-wallet2"></i>
        </div>
        <div>
            <p class="donasi-stat-label">Total Transaksi</p>
            <h3 class="donasi-stat-value text-blue">{{ number_format($totalDonasiCount ?? $donasi->total(), 0, ',', '.') }}</h3>
        </div>
    </div>

    <div class="donasi-stat-card">
        <div class="donasi-stat-icon icon-gold">
            <i class="bi bi-cash-stack"></i>
        </div>
        <div>
            <p class="donasi-stat-label">Total Terkumpul (Settlement)</p>
            <h3 class="donasi-stat-value text-gold">Rp {{ number_format($totalTerkumpul ?? 0, 0, ',', '.') }}</h3>
            <small class="text-muted">Hanya pembayaran yang sudah settlement</small>
        </div>
    </div>

    <div class="donasi-stat-card">
        <div class="donasi-stat-icon icon-green">
            <i class="bi bi-check-circle"></i>
        </div>
        <div>
            <p class="donasi-stat-label">Donasi Berhasil</p>
            <h3 class="donasi-stat-value text-green">{{ number_format($settlementCount ?? 0, 0, ',', '.') }}</h3>
        </div>
    </div>

    <div class="donasi-stat-card">
        <div class="donasi-stat-icon icon-blue">
            <i class="bi bi-graph-up-arrow"></i>
        </div>
        <div>
            <p class="donasi-stat-label">Rasio Pembayaran Berhasil</p>
            <h3 class="donasi-stat-value text-blue">{{ number_format($paymentSuccessRate ?? 0, 1, ',', '.') }}%</h3>
            <small class="text-muted">Dari seluruh transaksi pada hasil filter</small>
        </div>
    </div>

    <div class="donasi-stat-card">
        <div class="donasi-stat-icon icon-orange">
            <i class="bi bi-hourglass-split"></i>
        </div>
        <div>
            <p class="donasi-stat-label">Menunggu (Pending)</p>
            <h3 class="donasi-stat-value text-orange">{{ number_format($pendingCount ?? 0, 0, ',', '.') }}</h3>
        </div>
    </div>

    <div class="donasi-stat-card">
        <div class="donasi-stat-icon icon-red">
            <i class="bi bi-calendar-x"></i>
        </div>
        <div>
            <p class="donasi-stat-label">Kedaluwarsa</p>
            <h3 class="donasi-stat-value text-red">{{ number_format($expireCount ?? 0, 0, ',', '.') }}</h3>
        </div>
    </div>

</section>

    <section class="wa-overview" aria-label="Ringkasan status WhatsApp">
        <div class="wa-overview-heading">
            <div>
                <h2>Monitoring WhatsApp</h2>
                <p>Ringkasan status pesan pada transaksi yang sesuai filter.</p>
            </div>
            <span class="wa-overview-note"><i class="bi bi-arrow-repeat"></i> Diperbarui saat halaman dimuat</span>
        </div>
        <div class="wa-summary-grid">
            @foreach ([
                'sent' => ['Terkirim', 'bi-send', 'wa-tone-blue'],
                'delivered' => ['Diterima', 'bi-check2-circle', 'wa-tone-cyan'],
                'read' => ['Dibaca', 'bi-eye', 'wa-tone-green'],
                'replied' => ['Dibalas', 'bi-chat-dots', 'wa-tone-purple'],
                'failed' => ['Gagal', 'bi-exclamation-circle', 'wa-tone-red'],
                'not_sent' => ['Belum dikirim', 'bi-clock', 'wa-tone-muted'],
            ] as $key => [$label, $icon, $tone])
                <div class="wa-summary-card">
                    <span class="wa-summary-icon {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                    <span class="wa-summary-copy"><small>{{ $label }}</small><strong>{{ number_format($whatsappCounts[$key] ?? 0, 0, ',', '.') }}</strong></span>
                </div>
            @endforeach
        </div>
    </section>

    {{-- ========================================================== --}}
    {{-- DATA DONASI --}}
    {{-- ========================================================== --}}
    <section class="ob-card ob-card-lg mt-4">

        <div class="card-topbar">
            <div>
                <h2>Data Transaksi Donasi</h2>
                <p class="card-subtitle">
                    Kelola dan pantau seluruh transaksi donasi masuk di platform OrangBaik.id.
                </p>
            </div>

            <div class="card-actions">
                <a href="{{ route('admin.donasi.export', request()->query()) }}" class="btn-primary"
                    title="Export seluruh data donasi sesuai filter untuk analisis">
                    <i class="bi bi-file-earmark-spreadsheet"></i>
                    <span>Export Analisis</span>
                </a>
                <a href="{{ route('admin.donasi.export-research', request()->query()) }}" class="btn-secondary"
                    title="Export data donasi dengan format khusus R&D">
                    <i class="bi bi-file-earmark-spreadsheet"></i>
                    <span>Export R&D</span>
                </a>
            </div>
        </div>

        {{-- Filter Bar --}}
        <x-admin.filter :action="route('admin.donasi.index')" search-label="Cari Donatur / Fundraiser" search-placeholder="Nama, email, HP, nama / alias fundraiser">
            <x-admin.filter-check name="campaign_id" label="Campaign" all="Semua campaign" searchable
                :options="$campaigns->mapWithKeys(fn ($c) => [$c->id => Str::limit($c->judul, 60)])->all()" />
            <x-admin.filter-check name="status" label="Status Pembayaran" all="Semua status"
                :options="['pending' => 'Menunggu Pembayaran', 'settlement' => 'Berhasil', 'failed' => 'Gagal', 'expired' => 'Kedaluwarsa']" />
            <x-admin.filter-check name="whatsapp_status" label="Status WhatsApp" all="Semua status WhatsApp"
                :options="['not_sent' => 'Belum dikirim', 'sent' => 'Terkirim', 'delivered' => 'Diterima', 'read' => 'Dibaca', 'replied' => 'Dibalas', 'failed' => 'Gagal']" />
            <x-admin.filter-check name="payment_channel_id" label="Payment Channel" all="Semua channel" searchable
                :options="$paymentChannels->mapWithKeys(fn ($p) => [$p->id => $p->name . ($p->gateway ? ' · ' . $p->gateway->name : '')])->all()" />
            <label class="ob-filter-field">
                <span class="ob-filter-label">Dari Tanggal</span>
                <input type="date" name="date_from" value="{{ is_string(request('date_from')) ? request('date_from') : '' }}">
            </label>
            <label class="ob-filter-field">
                <span class="ob-filter-label">Sampai Tanggal</span>
                <input type="date" name="date_to" value="{{ is_string(request('date_to')) ? request('date_to') : '' }}">
            </label>
        </x-admin.filter>

        <div class="table-wrapper">

            <table class="data-table donasi-table">

                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Campaign & Fundraiser</th>
                        <th>Donatur</th>
                        <th>Nominal & Pembayaran</th>
                        <th>Settlement / Dana</th>
                        <th>WhatsApp</th>
                        <th>Tanggal</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>

                <tbody>

                    @forelse($donasi as $item)

                        @php
                            $pembayaran = $item->pembayaran;
                            $status = $pembayaran->transaction_status ?? 'pending';

                            $badgeClass = match ($status) {
                                'settlement' => 'badge-green',
                                'pending' => 'badge-yellow',
                                'failed' => 'badge-red',
                                'expired', 'expire' => 'badge-gray',
                                default => 'badge-gray',
                            };

                            $icon = match ($status) {
                                'settlement' => 'bi-check-circle-fill',
                                'pending' => 'bi-hourglass-split',
                                'failed' => 'bi-x-circle-fill',
                                'expired', 'expire' => 'bi-clock-history',
                                default => 'bi-clock-history',
                            };

                            $channelName = $pembayaran?->paymentChannel?->name
                                ?? ($pembayaran?->payment_type ? ucfirst($pembayaran->payment_type) : '-');
                        @endphp

                        <tr>
                            <td>{{ $loop->iteration + ($donasi->currentPage() - 1) * $donasi->perPage() }}</td>

                            <td class="donasi-primary-cell">
                                @if($item->campaign)
                                    <a href="{{ route('admin.campaign.show', $item->campaign_id) }}" class="fw-semibold">
                                        {{ Str::limit($item->campaign->judul, 42) }}
                                    </a>
                                @else
                                    <span class="text-muted">Tanpa campaign</span>
                                @endif
                                <small class="d-block text-muted mt-1">
                                    <i class="bi bi-person-heart"></i>
                                    @if ($item->fundraiser_id && $item->fundraiser)
                                        {{ $item->fundraiser->user?->name ?? 'Fundraiser' }}{{ $item->fundraiser->alias ? ' · @' . $item->fundraiser->alias : '' }}
                                    @else
                                        Orangbaik
                                    @endif
                                </small>
                            </td>

                            <td class="donasi-primary-cell">
                                <p class="cell-title mb-0">{{ $item->is_anonim ? 'Hamba Allah (Anonim)' : ($item->nama_donatur ?: '-') }}</p>
                                <small class="d-block text-muted">{{ $item->email ?? '-' }}</small>
                                <small class="d-block text-muted mt-1"><i class="bi bi-whatsapp"></i> {{ $item->donor_phone ?? '-' }}</small>
                            </td>

                            <td class="donasi-payment-cell">
                                <strong class="d-block text-dark">Rp {{ number_format($item->nominal, 0, ',', '.') }}</strong>
                                <span class="badge {{ $badgeClass }} mt-1">
                                    <i class="bi {{ $icon }}"></i>
                                    {{ match ($status) { 'settlement' => 'Berhasil', 'pending' => 'Menunggu Pembayaran', 'failed' => 'Gagal', 'expired', 'expire' => 'Kedaluwarsa', default => ucfirst($status) } }}
                                </span>
                                <small class="d-block text-muted mt-1">{{ $channelName }}</small>
                            </td>

                            <td class="settlement-cell">
                                @if ($pembayaran && $status === 'settlement')
                                    @if ($pembayaran->resolvedGateway()?->code === 'flip')
                                        <span class="d-block small">
                                            <strong>Flip:</strong>
                                            {{ $pembayaran->flip_settlement_status ?: 'Belum tersinkron' }}
                                        </span>
                                        @if ($pembayaran->flip_settlement_at)
                                            <span class="d-block text-muted small">
                                                {{ $pembayaran->flip_settlement_at->format('d/m/Y H:i') }}
                                            </span>
                                        @endif
                                    @else
                                        <span class="d-block text-muted small">Settlement Flip: Tidak berlaku</span>
                                    @endif

                                    @if ($pembayaran->funds_received_at)
                                        <span class="badge badge-green mt-1">Dana diterima</span>
                                        <span class="d-block text-muted small">
                                            {{ $pembayaran->funds_received_at->format('d/m/Y H:i') }}
                                        </span>
                                    @else
                                        <span class="badge badge-yellow mt-1">Belum dikonfirmasi</span>
                                        <form action="{{ route('admin.donasi.confirm-funds-received', $item->id) }}"
                                              method="POST" class="mt-1"
                                              onsubmit="return confirm('Pastikan dana donasi ini benar-benar sudah masuk ke rekening organisasi berdasarkan mutasi bank. Lanjutkan konfirmasi?');">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="action-link"
                                                    style="border:0;background:transparent;color:#15803d;cursor:pointer;padding:0;">
                                                <i class="bi bi-check2-circle"></i> Konfirmasi
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>

                            <td>
                                @if($pembayaran)
                                    @php
                                        $waStatus = $pembayaran->whatsapp_delivery_status ?? 'not_sent';
                                        $waLabel = match ($waStatus) {
                                            'sent' => 'Terkirim', 'delivered' => 'Diterima',
                                            'read' => 'Dibaca', 'replied' => 'Dibalas',
                                            'failed' => 'Gagal', default => 'Belum dikirim',
                                        };
                                        $waBadge = in_array($waStatus, ['read', 'replied'], true) ? 'badge-green' : ($waStatus === 'failed' ? 'badge-red' : 'badge-gray');
                                    @endphp
                                    <span class="badge {{ $waBadge }}">{{ $waLabel }}</span>
                                    <form action="{{ route('admin.donasi.whatsapp.follow-up', $item->id) }}" method="POST" class="mt-1">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="followed_up" value="{{ $pembayaran->whatsapp_followed_up_at ? '0' : '1' }}">
                                        <button type="submit" class="action-link" style="border:0;background:transparent;color:#15803d;cursor:pointer;padding:0;">
                                            {{ $pembayaran->whatsapp_followed_up_at ? 'Batalkan follow-up' : 'Tandai follow-up' }}
                                        </button>
                                    </form>
                                    @if($pembayaran->whatsapp_followed_up_at)
                                        <small class="d-block text-muted">{{ $pembayaran->whatsapp_followed_up_at->format('d/m/Y H:i') }}</small>
                                    @endif
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>

                            <td>
                                <span class="d-block">{{ $item->created_at->format('d/m/Y H:i') }}</span>
                                @if($pembayaran && $pembayaran->paid_at)
                                    <span class="badge badge-green mt-1" title="Waktu pembayaran berhasil">
                                        <i class="bi bi-check2"></i>
                                        {{ \Carbon\Carbon::parse($pembayaran->paid_at)->format('d/m/Y H:i') }}
                                    </span>
                                @endif
                            </td>

                            <td class="text-center">
                                <div class="action-group">

                                    <a href="{{ \App\Support\ReturnUrl::with(route('admin.donasi.show', $item->id)) }}" class="action-link link-blue"
                                        title="Lihat detail donasi & bukti transfer">
                                        <i class="bi bi-eye"></i>
                                        Detail
                                    </a>

                                    @if($item->whatsapp_url)
                                        <form action="{{ route('admin.donasi.whatsapp.send', $item->id) }}" method="POST" style="display:inline;">
                                            @csrf
                                            <button type="submit" class="action-link" style="border:0; background:transparent; color:#16a34a; cursor:pointer;"
                                                    title="Kirim {{ $status === 'pending' ? 'follow-up pembayaran' : 'e-kwitansi' }} melalui Fonnte">
                                                <i class="bi bi-whatsapp"></i>
                                                {{ $status === 'pending' ? 'Follow-up' : 'E-Kwitansi' }}
                                            </button>
                                        </form>
                                    @else
                                        <span class="action-link text-muted" style="opacity:0.4; cursor:not-allowed;" title="Nomor WhatsApp atau status transaksi tidak memenuhi syarat">
                                            <i class="bi bi-whatsapp"></i>
                                            WA
                                        </span>
                                    @endif

                                    @if(in_array($status, ['failed', 'expired', 'expire'], true))
                                        <form action="{{ route('admin.donasi.destroy', $item->id) }}" method="POST"
                                              onsubmit="return confirm('Hapus donasi gagal/kedaluwarsa ini secara permanen? Data pembayaran terkait juga akan dihapus. Tindakan ini tidak dapat dibatalkan.');"
                                              style="display:inline;">
                                            @csrf
                                            @include('admin.partials.return-to')
                                            @method('DELETE')
                                            <button type="submit" class="action-link" style="border:0;background:transparent;color:#dc3545;cursor:pointer;"
                                                    title="Hapus donasi gagal/kedaluwarsa">
                                                <i class="bi bi-trash"></i> Hapus
                                            </button>
                                        </form>
                                    @else
                                        <span class="action-link text-muted" style="opacity:0.45; cursor:not-allowed;"
                                              title="Donasi pending atau berhasil tidak dapat dihapus demi menjaga rekam jejak transaksi">
                                            <i class="bi bi-lock"></i> Hapus
                                        </span>
                                    @endif

                                </div>
                            </td>
                        </tr>

                    @empty

                        <tr>
                            <td colspan="8" class="empty-state text-center py-5">
                                <div class="empty-state-content">
                                    <i class="bi bi-inbox text-muted" style="font-size: 2.5rem;"></i>
                                    <p class="mt-2 text-muted fw-semibold">{{ request()->hasAny(['search', 'campaign_id', 'status', 'whatsapp_status', 'payment_channel_id', 'date_from', 'date_to']) && collect(request()->only(['search', 'campaign_id', 'status', 'whatsapp_status', 'payment_channel_id', 'date_from', 'date_to']))->filter()->isNotEmpty() ? 'Tidak ada donasi yang cocok dengan filter. Ubah atau reset filter.' : 'Belum ada data donasi.' }}</p>
                                </div>
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        {{-- Pagination Footer --}}
        <div class="pagination-wrapper">
            <div class="pagination-info">
                Menampilkan <strong>{{ $donasi->firstItem() ?? 0 }}</strong> -
                <strong>{{ $donasi->lastItem() ?? 0 }}</strong> dari <strong>{{ $donasi->total() }}</strong> donasi
            </div>
            <div class="pagination-links">
                {{ $donasi->links() }}
            </div>
        </div>

    </section>

@endsection