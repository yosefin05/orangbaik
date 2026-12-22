@extends('layouts.admin')

@section('page-title', 'Kelola Campaign')

@push('styles')
<style>
    .campaign-admin-head{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;flex-wrap:wrap}
    .campaign-admin-head h2{margin:0 0 6px;font-size:1.35rem;font-weight:750}
    .campaign-admin-head p{margin:0;color:#64748b}
    .campaign-admin-actions{display:flex;gap:10px;flex-wrap:wrap}
    .campaign-overview{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:18px 0}
    .campaign-overview-card{background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:17px;display:flex;align-items:center;gap:13px;min-width:0}
    .campaign-overview-icon{width:42px;height:42px;border-radius:12px;display:grid;place-items:center;font-size:19px;flex:0 0 auto}
    .campaign-overview-label{font-size:12px;color:#64748b;margin:0 0 4px}
    .campaign-overview-value{font-size:23px;line-height:1.1;font-weight:800;margin:0;color:#0f172a}
    .campaign-filter{display:grid;grid-template-columns:minmax(200px,2fr) minmax(150px,1fr) minmax(150px,1fr) auto;gap:12px;align-items:end;margin:20px 0;padding:16px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:12px}
    .campaign-filter label{display:block;font-size:12px;font-weight:650;color:#475569;margin-bottom:6px}
    .campaign-filter input,.campaign-filter select{width:100%;min-height:40px;border:1px solid #cbd5e1;border-radius:8px;padding:8px 10px;background:#fff}
    .campaign-admin-table .campaign-name{font-weight:700;color:#0f172a;margin:0;max-width:260px}
    .campaign-admin-table .campaign-meta{font-size:12px;color:#64748b;margin-top:4px}
    .campaign-admin-table .table-thumbnail{width:96px;height:54px;aspect-ratio:16/9;object-fit:contain;object-position:center;background:#f1f5f9;border-radius:8px}
    .campaign-admin-table .action-group{display:flex;align-items:center;justify-content:center;gap:10px;flex-wrap:wrap}
    .campaign-status{display:inline-flex;align-items:center;gap:6px;padding:6px 10px;border-radius:999px;font-size:12px;font-weight:700;white-space:nowrap}
    .campaign-status.active{background:#dcfce7;color:#166534}.campaign-status.pending{background:#fef3c7;color:#92400e}
    .campaign-status.expired{background:#e2e8f0;color:#334155}.campaign-status.rejected,.campaign-status.inactive{background:#fee2e2;color:#991b1b}
    .campaign-status.upcoming{background:#dbeafe;color:#1e40af}
    .campaign-type{font-size:12px;font-weight:650;color:#475569}
    @media(max-width:900px){.campaign-overview{grid-template-columns:repeat(2,minmax(0,1fr))}.campaign-filter{grid-template-columns:1fr 1fr}}
    @media(max-width:560px){.campaign-overview{grid-template-columns:1fr 1fr;gap:8px}.campaign-overview-card{padding:12px;gap:9px}.campaign-overview-value{font-size:19px}.campaign-filter{grid-template-columns:1fr}}
</style>
@endpush

@section('content')
<section class="ob-card ob-card-lg">
    <div class="campaign-admin-head">
        <div>
            <h2>Kelola Campaign</h2>
            <p>Pantau status, persetujuan, dan masa aktif seluruh campaign OrangBaik.</p>
        </div>
        <div class="campaign-admin-actions">
            <a href="{{ route('admin.campaign.custom-url.index') }}" class="btn-primary">
                <i class="bi bi-link-45deg"></i><span>Kelola Custom URL</span>
            </a>
            <a href="{{ route('campaign.create') }}" class="btn-primary">
                <i class="bi bi-plus-lg"></i><span>Tambah Campaign</span>
            </a>
        </div>
    </div>

    <div class="campaign-overview">
        <div class="campaign-overview-card">
            <div class="campaign-overview-icon" style="background:#dcfce7;color:#15803d"><i class="bi bi-check-circle-fill"></i></div>
            <div><p class="campaign-overview-label">Campaign Aktif</p><p class="campaign-overview-value">{{ number_format($stats['active'] ?? 0, 0, ',', '.') }}</p></div>
        </div>
        <div class="campaign-overview-card">
            <div class="campaign-overview-icon" style="background:#fef3c7;color:#b45309"><i class="bi bi-hourglass-split"></i></div>
            <div><p class="campaign-overview-label">Menunggu Persetujuan</p><p class="campaign-overview-value">{{ number_format($stats['pending'] ?? 0, 0, ',', '.') }}</p></div>
        </div>
        <div class="campaign-overview-card">
            <div class="campaign-overview-icon" style="background:#e2e8f0;color:#475569"><i class="bi bi-calendar-x"></i></div>
            <div><p class="campaign-overview-label">Kedaluwarsa</p><p class="campaign-overview-value">{{ number_format($stats['expired'] ?? 0, 0, ',', '.') }}</p></div>
        </div>
        <div class="campaign-overview-card">
            <div class="campaign-overview-icon" style="background:#fee2e2;color:#b91c1c"><i class="bi bi-x-circle-fill"></i></div>
            <div><p class="campaign-overview-label">Ditolak</p><p class="campaign-overview-value">{{ number_format($stats['rejected'] ?? 0, 0, ',', '.') }}</p></div>
        </div>
    </div>

    <form action="{{ route('admin.campaign.index') }}" method="GET" class="campaign-filter">
        <div>
            <label for="campaign-search">Cari campaign / penggalang</label>
            <input id="campaign-search" type="search" name="search" value="{{ request('search') }}" placeholder="Masukkan judul atau nama penggalang">
        </div>
        <div>
            <label for="campaign-status">Status campaign</label>
            <select id="campaign-status" name="status">
                <option value="">Semua status</option>
                <option value="active" @selected(request('status') === 'active')>Aktif</option>
                <option value="pending" @selected(request('status') === 'pending')>Menunggu Persetujuan Admin</option>
                <option value="expired" @selected(request('status') === 'expired')>Kedaluwarsa</option>
                <option value="rejected" @selected(request('status') === 'rejected')>Ditolak</option>
                <option value="upcoming" @selected(request('status') === 'upcoming')>Akan Datang</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Tidak Aktif</option>
            </select>
        </div>
        <div>
            <label for="campaign-type">Tipe campaign</label>
            <select id="campaign-type" name="type">
                <option value="">Semua tipe</option>
                <option value="regular" @selected(request('type') === 'regular')>Regular</option>
                <option value="emergency" @selected(request('type') === 'emergency')>Darurat</option>
                <option value="sustainable" @selected(request('type') === 'sustainable')>Berkelanjutan</option>
            </select>
        </div>
        <div style="display:flex;gap:8px">
            <button type="submit" class="btn-primary"><i class="bi bi-search"></i> Filter</button>
            <a href="{{ route('admin.campaign.index') }}" class="action-link link-blue" style="align-self:center">Reset</a>
        </div>
    </form>

    <div class="table-wrapper">
        <table class="data-table campaign-admin-table">
            <thead>
                <tr>
                    <th>Campaign</th>
                    <th>Kategori</th>
                    <th>Penggalang Dana</th>
                    <th>Target Donasi</th>
                    <th>Status</th>
                    <th>Tipe</th>
                    <th>Update</th>
                    <th>Hero Beranda</th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($campaign as $item)
                    @php
                        $statusText = $item->getStatusText();
                        $statusClass = match ($statusText) {
                            'Aktif' => 'active',
                            'Menunggu Persetujuan Admin' => 'pending',
                            'Kedaluwarsa' => 'expired',
                            'Ditolak', 'Tidak Aktif' => 'rejected',
                            'Akan Datang' => 'upcoming',
                            default => 'inactive',
                        };
                        $typeLabel = match ($item->campaign_type) {
                            'emergency' => 'Darurat',
                            'sustainable' => 'Berkelanjutan',
                            default => 'Regular',
                        };
                    @endphp
                    <tr>
                        <td>
                            <div style="display:flex;align-items:center;gap:11px;min-width:210px">
                                @if($item->thumbnail)
                                    <img src="{{ asset('storage/' . $item->thumbnail) }}" alt="{{ $item->judul }}" class="table-thumbnail">
                                @else
                                    <div class="table-thumbnail" style="display:grid;place-items:center;background:#f1f5f9;color:#94a3b8"><i class="bi bi-image"></i></div>
                                @endif
                                <div>
                                    <p class="campaign-name">{{ \Illuminate\Support\Str::limit($item->judul, 52) }}</p>
                                    <p class="campaign-meta">ID #{{ $item->id }}</p>
                                </div>
                            </div>
                        </td>
                        <td>{{ $item->kategori->nama_kategori ?? '-' }}</td>
                        <td>{{ $item->penggalangDana->nama_penggalang ?? '-' }}</td>
                        <td><strong>Rp {{ number_format($item->target_donasi, 0, ',', '.') }}</strong></td>
                        <td>
                            @if ($item->publication_status === 'draft')
                                <span class="campaign-status inactive">Draft</span>
                            @else
                                <span class="campaign-status {{ $statusClass }}">{{ $statusText }}</span>
                            @endif
                        </td>
                        <td><span class="campaign-type">{{ $typeLabel }}</span></td>
                        <td><span class="badge badge-blue">{{ $item->campaignUpdates->count() }} update</span></td>
                        <td>
                            <form action="{{ route('admin.campaign.hero.update', $item) }}" method="POST">
                                @csrf
                                @include('admin.partials.return-to')
                                @method('PATCH')
                                <input type="hidden" name="is_featured_hero" value="{{ $item->is_featured_hero ? 0 : 1 }}">
                                <button type="submit" class="action-link {{ $item->is_featured_hero ? 'link-yellow' : 'link-blue' }}" {{ (!$item->is_featured_hero && (!$item->is_active || ($item->campaign_type !== 'regular' && $item->approval_status !== 'approved'))) ? 'disabled title=Campaign belum aktif/disetujui' : '' }}>
                                    <i class="bi {{ $item->is_featured_hero ? 'bi-star-fill' : 'bi-star' }}"></i>
                                    {{ $item->is_featured_hero ? 'Pilihan Hero' : 'Tampilkan' }}
                                </button>
                            </form>
                        </td>
                        <td class="text-center">
                            <div class="action-group">
                                <a href="{{ \App\Support\ReturnUrl::with(route('admin.campaign.show', $item)) }}" class="action-link link-blue" title="Detail campaign"><i class="bi bi-eye"></i> Detail</a>
                                <a href="{{ route('campaign.edit', $item) }}" class="action-link link-yellow" title="Edit campaign"><i class="bi bi-pencil-square"></i> Edit</a>
                                <form action="{{ route('admin.campaign.destroy', $item) }}" method="POST" onsubmit="return confirm('Hapus campaign ini? Campaign yang memiliki riwayat donasi akan otomatis ditolak penghapusannya.');">
                                    @csrf
                                    @include('admin.partials.return-to')
                                    @method('DELETE')
                                    <button type="submit" class="action-link link-red" title="Hapus campaign"><i class="bi bi-trash"></i> Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="empty-state text-center py-5">
                        <i class="bi bi-inbox text-muted" style="font-size:2.3rem"></i>
                        <p class="mt-2 mb-0 text-muted fw-semibold">Tidak ada campaign yang sesuai dengan filter.</p>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="pagination-wrapper">
        <div class="pagination-info">Menampilkan <strong>{{ $campaign->firstItem() ?? 0 }}</strong> - <strong>{{ $campaign->lastItem() ?? 0 }}</strong> dari <strong>{{ $campaign->total() }}</strong> campaign</div>
        <div class="pagination-links">{{ $campaign->links() }}</div>
    </div>
</section>

@endsection


