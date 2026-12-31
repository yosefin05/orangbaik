@extends('layouts.admin')

@section('page-title', 'Riwayat WhatsApp Fonnte')

@section('content')
<section class="ob-card ob-card-lg">
    <div class="card-topbar">
        <div>
            <h2>Riwayat WhatsApp Fonnte</h2>
            <p class="card-subtitle">Riwayat pesan hasil impor dan webhook. Pesan yang tidak dapat dipasangkan ke pembayaran tetap tercatat di sini.</p>
        </div>
        <div class="card-actions">
            <a href="{{ route('admin.donasi.index') }}" class="btn-secondary">Kembali ke Donasi</a>
        </div>
    </div>

    <div class="donasi-stats-grid mt-3">
        <div class="donasi-stat-card"><div><p class="donasi-stat-label">Total Pesan</p><h3 class="donasi-stat-value">{{ number_format($totalMessages) }}</h3></div></div>
        <div class="donasi-stat-card"><div><p class="donasi-stat-label">Pesan Keluar</p><h3 class="donasi-stat-value">{{ number_format($outboundCount) }}</h3></div></div>
        <div class="donasi-stat-card"><div><p class="donasi-stat-label">Pesan Masuk</p><h3 class="donasi-stat-value">{{ number_format($inboundCount) }}</h3></div></div>
        <div class="donasi-stat-card"><div><p class="donasi-stat-label">Dibaca</p><h3 class="donasi-stat-value">{{ number_format($readCount) }}</h3></div></div>
        <div class="donasi-stat-card"><div><p class="donasi-stat-label">Dibalas</p><h3 class="donasi-stat-value">{{ number_format($repliedCount) }}</h3></div></div>
    </div>

    <form method="GET" class="d-flex flex-wrap gap-2 my-3">
        <select name="direction" class="form-select" style="max-width:180px">
            <option value="">Semua arah</option>
            <option value="outbound" @selected(($filters['direction'] ?? '') === 'outbound')>Pesan keluar</option>
            <option value="inbound" @selected(($filters['direction'] ?? '') === 'inbound')>Pesan masuk</option>
        </select>
        <select name="status" class="form-select" style="max-width:180px">
            <option value="">Semua status</option>
            @foreach(['unknown' => 'Belum diketahui', 'sent' => 'Terkirim (API)', 'delivered' => 'Diterima', 'read' => 'Dibaca', 'replied' => 'Dibalas', 'failed' => 'Gagal'] as $value => $label)
                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <input type="search" name="q" class="form-control" style="max-width:280px" value="{{ $filters['q'] ?? '' }}" placeholder="Cari ID, target, atau pesan">
        <button class="btn-primary" type="submit">Filter</button>
        <a class="btn-secondary" href="{{ route('admin.donasi.whatsapp-history') }}">Reset</a>
    </form>

    <div class="table-responsive">
        <table class="table data-table">
            <thead><tr><th>Waktu</th><th>Arah</th><th>Target / Pengirim</th><th>Pesan</th><th>Status</th><th>State Fonnte</th><th>ID Fonnte</th><th>Sumber</th></tr></thead>
            <tbody>
            @forelse($messages as $item)
                <tr>
                    <td class="text-nowrap">{{ $item->requested_at?->format('d/m/Y H:i:s') ?? $item->created_at?->format('d/m/Y H:i') ?? '-' }}</td>
                    <td>{{ $item->direction === 'inbound' ? 'Masuk' : 'Keluar' }}</td>
                    <td class="text-nowrap">{{ $item->target ?: '-' }}</td>
                    <td style="min-width:220px;max-width:420px;white-space:pre-wrap;overflow-wrap:anywhere">{{ $item->message ?: '-' }}</td>
                    <td>
                        @php($labels = ['unknown' => 'Belum diketahui', 'sent' => 'Terkirim (API)', 'delivered' => 'Diterima', 'read' => 'Dibaca', 'replied' => 'Dibalas', 'failed' => 'Gagal'])
                        <span class="badge {{ in_array($item->delivery_status, ['read', 'replied'], true) ? 'badge-green' : ($item->delivery_status === 'failed' ? 'badge-red' : 'badge-gray') }}">{{ $labels[$item->delivery_status] ?? $item->delivery_status }}</span>
                    </td>
                    <td>{{ $item->state ?: '-' }}</td>
                    <td class="text-break">{{ $item->message_id ?: '-' }}</td>
                    <td>{{ $item->source }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-4">Belum ada riwayat pesan Fonnte.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $messages->links() }}</div>
</section>
@endsection
