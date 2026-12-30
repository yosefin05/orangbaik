@extends('layouts.admin')

@section('page-title', 'Kelola Fundraiser')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin/fundraiser/index.css') }}?v={{ filemtime(public_path('css/admin/fundraiser/index.css')) }}">
@endpush

@section('content')
<section class="ob-card ob-card-lg">
    <div class="fundraiser-admin-head">
        <div>
            <h2>Kelola Fundraiser</h2>
            <p>Pantau seluruh fundraiser, tautan referral, status, dan hasil donasi yang sudah settlement.</p>
        </div>
        <div class="fundraiser-head-actions">
            <a href="{{ route('admin.campaign.index') }}" class="btn-secondary"><i class="bi bi-arrow-left"></i> Kembali ke Campaign</a>
            <a href="{{ route('admin.fundraiser.export', request()->except('page')) }}" class="btn-primary" title="Export data fundraiser sesuai filter ke Excel"><i class="bi bi-file-earmark-spreadsheet"></i> Export Excel</a>
        </div>
    </div>

    <div class="fundraiser-admin-stats">
        <div class="fundraiser-admin-stat"><span>Total Fundraiser</span><strong>{{ number_format($stats['total'], 0, ',', '.') }}</strong></div>
        <div class="fundraiser-admin-stat"><span>Fundraiser Aktif</span><strong>{{ number_format($stats['active'], 0, ',', '.') }}</strong></div>
        <div class="fundraiser-admin-stat"><span>Fundraiser Nonaktif</span><strong>{{ number_format($stats['inactive'], 0, ',', '.') }}</strong></div>
        <div class="fundraiser-admin-stat"><span>Campaign dengan Fundraiser</span><strong>{{ number_format($stats['campaigns'], 0, ',', '.') }}</strong></div>
    </div>

    <x-admin.filter :action="route('admin.fundraiser.index')" search-label="Cari Fundraiser / Campaign / Kode" search-placeholder="Nama, judul campaign, alias, kode">
        <x-admin.filter-check name="status" label="Status" all="Semua status" :options="['active' => 'Aktif', 'inactive' => 'Nonaktif']" />
        <x-admin.filter-check name="campaign_id" label="Campaign" all="Semua campaign" searchable
            :options="$campaignOptions->pluck('judul', 'id')->all()" />
    </x-admin.filter>

    <div class="table-wrapper fundraiser-table-wrap">
        <table class="data-table fundraiser-admin-table">
            <thead><tr>
                <th>Fundraiser</th><th>Campaign</th><th>Status</th><th>Hasil Settlement</th><th>Referral</th><th>Kelola</th>
            </tr></thead>
            <tbody>
            @forelse($fundraisers as $fundraiser)
                <tr>
                    <td data-label="Fundraiser">
                        <div>
                            <strong>{{ $fundraiser->user?->name ?? 'User tidak ditemukan' }}</strong>
                            <div class="fundraiser-muted">{{ $fundraiser->user?->email ?? '-' }}</div>
                            <div class="fundraiser-muted">Bergabung {{ $fundraiser->created_at?->format('d M Y') ?? '-' }}</div>
                        </div>
                    </td>
                    <td data-label="Campaign">
                        @if($fundraiser->campaign)
                            <a class="fundraiser-link" href="{{ route('admin.campaign.show', $fundraiser->campaign) }}">{{ $fundraiser->campaign->judul }}</a>
                        @else
                            <span class="fundraiser-muted">Campaign tidak ditemukan</span>
                        @endif
                    </td>
                    <td data-label="Status">
                        <div>
                            <span class="badge {{ $fundraiser->status === 'active' ? 'badge-green' : 'badge-red' }}">{{ $fundraiser->status === 'active' ? 'Aktif' : 'Nonaktif' }}</span>
                        </div>
                    </td>
                    <td data-label="Hasil">
                        <div>
                            <strong class="fundraiser-total">Rp {{ number_format($fundraiser->admin_settled_total, 0, ',', '.') }}</strong>
                            <div class="fundraiser-muted">{{ number_format($fundraiser->admin_settled_count, 0, ',', '.') }} donasi · {{ number_format($fundraiser->admin_unique_donors, 0, ',', '.') }} donatur</div>
                        </div>
                    </td>
                    <td data-label="Referral">
                        <div>
                            <code>{{ $fundraiser->referral_code }}</code>
                            <div class="fundraiser-links">
                                <a class="fundraiser-link" href="{{ $fundraiser->referral_url }}" target="_blank" rel="noopener noreferrer">Buka link</a>
                                @if($fundraiser->short_referral_url)
                                    <a class="fundraiser-link" href="{{ $fundraiser->short_referral_url }}" target="_blank" rel="noopener noreferrer">/{{ $fundraiser->short_alias }}</a>
                                @else
                                    <span class="fundraiser-muted">Alias belum diatur</span>
                                @endif
                            </div>
                        </div>
                    </td>
                    <td data-label="Kelola">
                        <details class="fundraiser-manage">
                            <summary><i class="bi bi-gear"></i> Kelola</summary>
                            <div class="fundraiser-actions">
                                <form method="POST" action="{{ route('admin.fundraiser.status.update', $fundraiser) }}">
                                    @csrf @method('PATCH')
                                    <select name="status" aria-label="Status fundraiser">
                                        <option value="active" @selected($fundraiser->status === 'active')>Aktif</option>
                                        <option value="inactive" @selected($fundraiser->status === 'inactive')>Nonaktif</option>
                                    </select>
                                    <button class="action-link link-blue" type="submit">Simpan</button>
                                </form>
                                <form method="POST" action="{{ route('admin.fundraiser.alias.update', $fundraiser) }}">
                                    @csrf @method('PATCH')
                                    <input name="short_alias" value="{{ $fundraiser->short_alias }}" placeholder="Alias pendek" aria-label="Alias pendek" minlength="3" maxlength="120">
                                    <button class="action-link link-blue" type="submit">Simpan</button>
                                </form>
                                <form method="POST" action="{{ route('admin.fundraiser.destroy', $fundraiser) }}" onsubmit="return confirm('Hapus fundraiser ini? Data donasi dan pembayaran tetap tersimpan, tetapi atribusi fundraiser akan dilepas.')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="action-link link-red"><i class="bi bi-trash"></i> Hapus fundraiser</button>
                                </form>
                            </div>
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-state text-center py-5">Belum ada data fundraiser yang sesuai.</td></tr>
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
