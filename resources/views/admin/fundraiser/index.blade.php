@extends('layouts.admin')

@section('page-title', 'Kelola Fundraiser')

@push('styles')
<style>
.fundraiser-admin-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;margin-bottom:18px}
.fundraiser-admin-head h2{margin:0 0 5px;font-size:1.35rem;font-weight:750}
.fundraiser-admin-head p{margin:0;color:#64748b}
.fundraiser-admin-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:18px 0}
.fundraiser-admin-stat{padding:16px;border:1px solid #e2e8f0;border-radius:12px;background:#fff;min-width:0}
.fundraiser-admin-stat span{display:block;color:#64748b;font-size:12px;margin-bottom:7px}
.fundraiser-admin-stat strong{font-size:22px;color:#0f172a;overflow-wrap:anywhere}
.fundraiser-admin-filter{display:grid;grid-template-columns:minmax(180px,2fr) minmax(150px,1fr) minmax(180px,1.4fr) auto;gap:10px;align-items:end;margin:18px 0;padding:14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px}
.fundraiser-admin-filter label{display:block;font-size:12px;font-weight:650;margin-bottom:6px;color:#475569}
.fundraiser-admin-filter input,.fundraiser-admin-filter select{width:100%;min-height:40px;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;background:#fff}
.fundraiser-admin-table{min-width:1120px}

.fundraiser-admin-table td{overflow-wrap:anywhere}
.fundraiser-admin-table .fundraiser-actions{display:flex;flex-direction:column;gap:9px;min-width:170px}
.fundraiser-admin-table .fundraiser-actions form{margin:0}
.fundraiser-admin-table .fundraiser-delete{display:inline-flex;align-items:center;gap:6px;border:1px solid #e2e8f0;background:#fff;color:#b42318;border-radius:8px;padding:7px 10px;font-size:12px;font-weight:650;cursor:pointer}
.fundraiser-admin-table .fundraiser-delete:hover{background:#fff5f5;border-color:#f2c5c5}
.fundraiser-admin-table .fundraiser-status-form select{max-width:120px;min-width:0}
.fundraiser-admin-table .fundraiser-alias-form{display:flex;gap:6px;flex-wrap:wrap}
.fundraiser-admin-table .fundraiser-alias-form input{min-width:0;width:125px;max-width:100%;padding:7px;border:1px solid #cbd5e1;border-radius:7px}
.fundraiser-admin-filter button{min-height:40px}
.fundraiser-admin-table code{overflow-wrap:anywhere}
@media(max-width:760px){
 .fundraiser-admin-filter{grid-template-columns:minmax(0,1fr)}
 .fundraiser-admin-head{align-items:stretch}
 .fundraiser-admin-head>a{align-self:flex-start}
 .fundraiser-admin-table{min-width:0;width:100%;border-collapse:separate;border-spacing:0 10px}
 .fundraiser-admin-table thead{display:none}
 .fundraiser-admin-table tbody{display:grid;gap:12px}
 .fundraiser-admin-table tbody tr{display:grid;grid-template-columns:minmax(0,1fr);padding:12px 14px;border:1px solid #e2e8f0;border-radius:12px;background:#fff;box-shadow:0 2px 8px rgba(15,23,42,.035)}
 .fundraiser-admin-table tbody tr:hover{background:#fff}
 .fundraiser-admin-table tbody td{display:grid;grid-template-columns:minmax(105px,38%) minmax(0,1fr);gap:10px;align-items:start;max-width:none!important;padding:8px 0;border-bottom:1px solid #f1f5f9;text-align:left!important}
 .fundraiser-admin-table tbody td:last-child{border-bottom:0;padding-bottom:2px}
 .fundraiser-admin-table tbody td:before{content:attr(data-label);font-size:10px;font-weight:750;letter-spacing:.04em;text-transform:uppercase;color:#64748b}
 .fundraiser-admin-table tbody td[colspan]:before{display:none}
 .fundraiser-admin-table .fundraiser-actions{min-width:0}
 .fundraiser-admin-table .fundraiser-alias-form input{width:100%;max-width:145px}
 .fundraiser-admin-table tbody tr td.empty-state{display:block;text-align:center!important}
 .fundraiser-admin-table tbody tr td.empty-state:before{display:none}
 .fundraiser-admin-table tbody tr td.empty-state{padding:18px 8px}
 .fundraiser-admin-table tbody tr td[colspan]{display:block}
}
@media(max-width:420px){
 .fundraiser-admin-stat{padding:11px}
 .fundraiser-admin-stat span{font-size:11px}
 .fundraiser-admin-stat strong{font-size:17px}
 .fundraiser-admin-table tbody td{grid-template-columns:100px minmax(0,1fr);gap:8px}
}

.fundraiser-admin-table code{font-size:11px;padding:4px 6px;background:#f1f5f9;border-radius:5px}
.fundraiser-status-form{display:flex;align-items:center;gap:6px}
.fundraiser-status-form select{max-width:110px;min-height:34px;border:1px solid #cbd5e1;border-radius:7px;padding:5px}
.fundraiser-link{color:#2563eb;text-decoration:none;font-weight:650}
.fundraiser-muted{font-size:12px;color:#64748b}
@media(max-width:900px){.fundraiser-admin-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.fundraiser-admin-filter{grid-template-columns:1fr 1fr}}
@media(max-width:560px){.fundraiser-admin-stats{gap:8px}.fundraiser-admin-stat{padding:12px}.fundraiser-admin-stat strong{font-size:18px}.fundraiser-admin-filter{grid-template-columns:1fr}}
</style>
@endpush

@section('content')
<section class="ob-card ob-card-lg">
    <div class="fundraiser-admin-head">
        <div>
            <h2>Kelola Fundraiser</h2>
            <p>Pantau seluruh fundraiser, tautan referral, status, dan hasil donasi yang sudah settlement.</p>
        </div>
        <a href="{{ route('admin.campaign.index') }}" class="btn-secondary"><i class="bi bi-arrow-left"></i> Kembali ke Campaign</a>
    </div>

    <div class="fundraiser-admin-stats">
        <div class="fundraiser-admin-stat"><span>Total Fundraiser</span><strong>{{ number_format($stats['total'], 0, ',', '.') }}</strong></div>
        <div class="fundraiser-admin-stat"><span>Fundraiser Aktif</span><strong>{{ number_format($stats['active'], 0, ',', '.') }}</strong></div>
        <div class="fundraiser-admin-stat"><span>Fundraiser Nonaktif</span><strong>{{ number_format($stats['inactive'], 0, ',', '.') }}</strong></div>
        <div class="fundraiser-admin-stat"><span>Campaign dengan Fundraiser</span><strong>{{ number_format($stats['campaigns'], 0, ',', '.') }}</strong></div>
    </div>

    <form method="GET" action="{{ route('admin.fundraiser.index') }}" class="fundraiser-admin-filter">
        <div>
            <label for="fundraiser-search">Cari fundraiser / campaign / kode</label>
            <input id="fundraiser-search" type="search" name="search" value="{{ request('search') }}" placeholder="Nama, judul campaign, alias, kode referral">
        </div>
        <div>
            <label for="fundraiser-status">Status</label>
            <select id="fundraiser-status" name="status">
                <option value="">Semua status</option>
                <option value="active" @selected(request('status') === 'active')>Aktif</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Nonaktif</option>
            </select>
        </div>
        <div>
            <label for="fundraiser-campaign">Campaign</label>
            <select id="fundraiser-campaign" name="campaign_id">
                <option value="">Semua campaign</option>
                @foreach($campaignOptions as $option)
                    <option value="{{ $option->id }}" @selected((string) request('campaign_id') === (string) $option->id)>{{ $option->judul }}</option>
                @endforeach
            </select>
        </div>
        <div style="display:flex;gap:8px">
            <button type="submit" class="btn-primary"><i class="bi bi-search"></i> Filter</button>
            <a href="{{ route('admin.fundraiser.index') }}" class="action-link link-blue" style="align-self:center">Reset</a>
        </div>
    </form>

    <div class="table-wrapper">
        <table class="data-table fundraiser-admin-table">
            <thead><tr>
                <th>Fundraiser</th><th>Campaign</th><th>Status</th><th>Bergabung</th>
                <th>Kode Referral</th><th>Donasi Settlement</th><th>Donatur Unik</th>
                <th>Total Settlement</th><th>Link Referral</th><th>Alias Pendek</th><th>Kelola Status</th>
            </tr></thead>
            <tbody>
            @forelse($fundraisers as $fundraiser)
                <tr>
                    <td data-label="Fundraiser">
                        <strong>{{ $fundraiser->user?->name ?? 'User tidak ditemukan' }}</strong>
                        <div class="fundraiser-muted">{{ $fundraiser->user?->email ?? '-' }}</div>
                    </td>
                    <td data-label="Campaign">
                        @if($fundraiser->campaign)
                            <a class="fundraiser-link" href="{{ route('admin.campaign.show', $fundraiser->campaign) }}">{{ $fundraiser->campaign->judul }}</a>
                        @else
                            <span class="fundraiser-muted">Campaign tidak ditemukan</span>
                        @endif
                    </td>
                    <td data-label="Status">
                        @if($fundraiser->status === 'active')
                            <span class="badge badge-green">Aktif</span>
                        @else
                            <span class="badge badge-red">Nonaktif</span>
                        @endif
                    </td>
                    <td data-label="Bergabung">{{ $fundraiser->created_at?->format('d M Y') ?? '-' }}</td>
                    <td data-label="Kode Referral"><code>{{ $fundraiser->referral_code }}</code></td>
                    <td data-label="Donasi Settlement">{{ number_format($fundraiser->admin_settled_count, 0, ',', '.') }}</td>
                    <td data-label="Donatur Unik">{{ number_format($fundraiser->admin_unique_donors, 0, ',', '.') }}</td>
                    <td data-label="Total Settlement"><strong>Rp {{ number_format($fundraiser->admin_settled_total, 0, ',', '.') }}</strong></td>
                    <td data-label="Link Referral"><a class="fundraiser-link" href="{{ $fundraiser->referral_url }}" target="_blank" rel="noopener noreferrer">Buka link</a></td>
                    <td data-label="Alias Pendek">
                        @if($fundraiser->short_referral_url)
                            <a class="fundraiser-link" href="{{ $fundraiser->short_referral_url }}" target="_blank" rel="noopener noreferrer">{{ $fundraiser->short_alias }}</a>
                        @else
                            <span class="fundraiser-muted">Belum diatur</span>
                        @endif
                    </td>
                    <td data-label="Kelola">
                        <div class="fundraiser-actions">
                        <form class="fundraiser-status-form" method="POST" action="{{ route('admin.fundraiser.status.update', $fundraiser) }}">
                            @csrf @method('PATCH')
                            <select name="status" aria-label="Status fundraiser">
                                <option value="active" @selected($fundraiser->status === 'active')>Aktif</option>
                                <option value="inactive" @selected($fundraiser->status === 'inactive')>Nonaktif</option>
                            </select>
                            <button class="action-link link-blue" type="submit">Simpan</button>
                        </form>
                        <form class="fundraiser-alias-form" method="POST" action="{{ route('admin.fundraiser.alias.update', $fundraiser) }}">
                            @csrf @method('PATCH')
                            <input name="short_alias" value="{{ $fundraiser->short_alias }}" placeholder="Alias pendek" minlength="3" maxlength="120" style="width:100%;max-width:150px;padding:6px;border:1px solid #cbd5e1;border-radius:6px">
                            <button class="action-link link-blue" type="submit">Simpan alias</button>
                        </form>
                        <form method="POST" action="{{ route('admin.fundraiser.destroy', $fundraiser) }}" onsubmit="return confirm('Hapus fundraiser ini? Data donasi dan pembayaran tetap tersimpan, tetapi atribusi fundraiser akan dilepas.')">
                            @csrf @method('DELETE')
                            <button type="submit" class="fundraiser-delete"><i class="bi bi-trash"></i> Hapus fundraiser</button>
                        </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="11" class="empty-state text-center py-5">Belum ada data fundraiser yang sesuai.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="pagination-wrapper">
        <div class="pagination-info">Menampilkan {{ $fundraisers->firstItem() ?? 0 }}–{{ $fundraisers->lastItem() ?? 0 }} dari {{ $fundraisers->total() }} fundraiser</div>
        <div class="pagination-links">{{ $fundraisers->links() }}</div>
    </div>
    <p class="fundraiser-muted" style="margin-top:12px">Data donasi hanya menghitung pembayaran berstatus settlement. Mengubah status fundraiser tidak menghapus referral maupun riwayat donasi.</p>
</section>
@endsection
