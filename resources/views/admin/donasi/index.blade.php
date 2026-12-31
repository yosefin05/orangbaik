@extends('layouts.admin')

@section('page-title', 'Kelola Donasi')

@section('content')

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
            <x-admin.filter-check name="status" label="Status" all="Semua status"
                :options="['pending' => 'Menunggu Pembayaran', 'settlement' => 'Berhasil', 'failed' => 'Gagal', 'expired' => 'Kedaluwarsa']" />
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
                        <th>Campaign</th>
                        <th>Fundraiser</th>
                        <th>Donatur</th>
                        <th>Nomor HP</th>
                        <th>Nominal</th>
                        <th>Status</th>
                        <th>Metode / Channel</th>
                        <th>Settlement / Dana Diterima</th>
                        <th>Monitoring WhatsApp</th>
                        <th>Tanggal</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>

                <tbody>

                    @forelse($donasi as $item)

                        @php
                            $pembayaran = $item->pembayaran;
                            $status = $pembayaran->transaction_status ?? 'pending';

                            $statusLabel = match (strtolower((string) $status)) {
                                'settlement', 'success', 'completed' => 'Berhasil',
                                'pending' => 'Menunggu Pembayaran',
                                'capture' => 'Pembayaran Diproses',
                                'authorize' => 'Menunggu Otorisasi',
                                'deny', 'failed', 'failure' => 'Gagal',
                                'expired', 'expire' => 'Kedaluwarsa',
                                'cancel', 'cancelled', 'canceled' => 'Dibatalkan',
                                'refund' => 'Dana Dikembalikan',
                                'partial_refund' => 'Pengembalian Sebagian',
                                'chargeback' => 'Sengketa Pembayaran',
                                'partial_chargeback' => 'Sengketa Sebagian',
                                default => 'Status Tidak Dikenal',
                            };

                            $badgeClass = match (strtolower((string) $status)) {
                                'settlement', 'success', 'completed' => 'badge-green',
                                'pending', 'capture', 'authorize' => 'badge-yellow',
                                'deny', 'failed', 'failure' => 'badge-red',
                                'expired', 'expire', 'cancel', 'cancelled', 'canceled' => 'badge-gray',
                                'refund', 'partial_refund', 'chargeback', 'partial_chargeback' => 'badge-blue',
                                default => 'badge-gray',
                            };

                            $icon = match (strtolower((string) $status)) {
                                'settlement', 'success', 'completed' => 'bi-check-circle-fill',
                                'pending', 'capture', 'authorize' => 'bi-hourglass-split',
                                'deny', 'failed', 'failure' => 'bi-x-circle-fill',
                                'expired', 'expire' => 'bi-clock-history',
                                'cancel', 'cancelled', 'canceled' => 'bi-slash-circle',
                                'refund', 'partial_refund' => 'bi-arrow-counterclockwise',
                                'chargeback', 'partial_chargeback' => 'bi-exclamation-triangle',
                                default => 'bi-info-circle',
                            };

                            $channelName = $pembayaran?->paymentChannel?->name
                                ?? ($pembayaran?->payment_type ? ucfirst($pembayaran->payment_type) : '-');
                        @endphp

                        <tr>
                            <td>{{ $loop->iteration + ($donasi->currentPage() - 1) * $donasi->perPage() }}</td>

                            <td>
                                @if($item->campaign)
                                    <a href="{{ route('admin.campaign.show', $item->campaign_id) }}" class="fw-semibold">
                                        {{ Str::limit($item->campaign->judul, 35) }}
                                    </a>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>

                            <td>
                                @if ($item->fundraiser_id && $item->fundraiser)
                                    <p class="cell-title mb-0">{{ $item->fundraiser->user?->name ?? 'Fundraiser' }}</p>
                                    @if ($item->fundraiser->alias)
                                        <span class="text-muted">{{ '@' . $item->fundraiser->alias }}</span>
                                    @endif
                                @else
                                    <span class="text-muted">Orangbaik</span>
                                @endif
                            </td>

                            <td>
                                <p class="cell-title mb-0">
                                    {{ $item->is_anonim ? 'Hamba Allah (Anonim)' : ($item->nama_donatur ?: '-') }}</p>
                                <span class="text-muted">{{ $item->email ?? '-' }}</span>
                            </td>

                            <td>
                                <span class="text-muted-strong">{{ $item->donor_phone ?? '-' }}</span>
                            </td>

                            <td>
                                <span class="fw-bold text-dark">
                                    Rp {{ number_format($item->nominal, 0, ',', '.') }}
                                </span>
                            </td>

                            <td>
                                <span class="badge {{ $badgeClass }}">
                                    <i class="bi {{ $icon }}"></i>
                                    {{ $statusLabel }}
                                </span>
                            </td>

                            <td>
                                <span class="badge badge-blue">
                                    {{ $channelName }}
                                </span>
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
                                @php
                                    $waMessages = $pembayaran?->fonnteMessages ?? collect();
                                    $latestOutbound = $waMessages
                                        ->where('direction', 'outbound')
                                        ->sortBy(fn ($message) => sprintf(
                                            '%020d-%020d',
                                            $message->requested_at?->timestamp ?? 0,
                                            $message->id
                                        ))
                                        ->last();
                                    $latestInbound = $waMessages
                                        ->where('direction', 'inbound')
                                        ->sortBy(fn ($message) => sprintf(
                                            '%020d-%020d',
                                            $message->requested_at?->timestamp ?? 0,
                                            $message->id
                                        ))
                                        ->last();

                                    // Status pada baris donasi mengikuti pesan outbound terbaru,
                                    // bukan status tertinggi dari seluruh pesan lama milik pembayaran.
                                    $waStatus = $latestOutbound?->delivery_status
                                        ?? $pembayaran?->whatsapp_delivery_status
                                        ?? 'not_sent';

                                    // Balasan hanya berlaku jika masuk setelah pesan outbound terbaru.
                                    $inboundTimestamp = $latestInbound?->requested_at?->timestamp;
                                    $outboundTimestamp = $latestOutbound?->requested_at?->timestamp;
                                    if (
                                        $latestInbound
                                        && $latestOutbound
                                        && $inboundTimestamp !== null
                                        && $outboundTimestamp !== null
                                        && (
                                            $inboundTimestamp > $outboundTimestamp
                                            || ($inboundTimestamp === $outboundTimestamp && $latestInbound->id > $latestOutbound->id)
                                        )
                                    ) {
                                        $waStatus = 'replied';
                                    }

                                    $waLabel = match ($waStatus) {
                                        'sent', 'delivered' => 'Terkirim',
                                        'read' => 'Dibaca',
                                        'replied' => 'Dibalas',
                                        'failed' => 'Gagal',
                                        default => 'Belum Terkirim',
                                    };
                                    $waBadge = match ($waStatus) {
                                        'read', 'replied' => 'badge-green',
                                        'delivered' => 'badge-blue',
                                        'sent' => 'badge-yellow',
                                        'failed' => 'badge-red',
                                        default => 'badge-gray',
                                    };
                                @endphp
                                <span class="badge {{ $waBadge }}">{{ $waLabel }}</span>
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
                            <td colspan="12" class="empty-state text-center py-5">
                                <div class="empty-state-content">
                                    <i class="bi bi-inbox text-muted" style="font-size: 2.5rem;"></i>
                                    <p class="mt-2 text-muted fw-semibold">{{ request()->hasAny(['search', 'campaign_id', 'status', 'payment_channel_id', 'date_from', 'date_to']) && collect(request()->only(['search', 'campaign_id', 'status', 'payment_channel_id', 'date_from', 'date_to']))->filter()->isNotEmpty() ? 'Tidak ada donasi yang cocok dengan filter. Ubah atau reset filter.' : 'Belum ada data donasi.' }}</p>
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