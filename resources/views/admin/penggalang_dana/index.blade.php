@extends('layouts.admin')

@section('page-title', 'Penggalang Dana')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/penggalang_dana/index.css') }}">
@endpush

@section('content')

    <section class="ob-card ob-card-lg">

        <div class="card-topbar">
            <div>
                <h2>Data Penggalang Dana</h2>
                <p class="card-subtitle">
                    Kelola pengajuan penggalang dana yang masuk ke platform OrangBaik.id.
                </p>
            </div>
        </div>

        {{-- Filter Bar --}}
        <form action="{{ route('admin.penggalang_dana.index') }}" method="GET" class="filter-bar mb-4">
            <div class="filter-field">
                <label>Cari Penggalang</label>
                <input type="text" name="search" placeholder="Nama / Email / User..." value="{{ request('search') }}">
            </div>

            <div class="filter-field">
                <label>Kategori</label>
                <select name="jenis_penggalang">
                    <option value="">Semua Kategori</option>
                    @foreach($categories ?? [] as $key => $label)
                        <option value="{{ $key }}" {{ request('jenis_penggalang') == $key ? 'selected' : '' }}>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="filter-field">
                <label>Status</label>
                <select name="status">
                    <option value="">Semua Status</option>
                    @foreach($statuses ?? ['pending', 'approved', 'rejected'] as $st)
                        <option value="{{ $st }}" {{ request('status') == $st ? 'selected' : '' }}>
                            {{ ucfirst($st) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn-primary">
                    <i class="bi bi-search"></i>
                    <span>Filter</span>
                </button>
                <a href="{{ route('admin.penggalang_dana.index') }}" class="action-link link-blue">
                    <i class="bi bi-arrow-counterclockwise"></i>
                    Reset
                </a>
            </div>
        </form>

        <div class="table-wrapper">

            <table class="data-table">

                <thead>
                    <tr>
                        <th>Foto</th>
                        <th>Nama Penggalang</th>
                        <th>User</th>
                        <th>Jenis</th>
                        <th>Status</th>
                        <th>Verified</th>
                        <th>Tanggal Daftar</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>

                <tbody>

                    @forelse($penggalangDana as $item)

                        <tr>
                            <td>
                                @if($item->foto_profil)
                                    <img src="{{ asset('storage/' . $item->foto_profil) }}" alt="{{ $item->nama_penggalang }}"
                                        class="table-avatar">
                                @else
                                    <div class="table-avatar table-avatar-placeholder">
                                        {{ strtoupper(substr($item->nama_penggalang, 0, 1)) }}
                                    </div>
                                @endif
                            </td>

                            <td>
                                <p class="cell-title">
                                    {{ $item->nama_penggalang }}
                                </p>
                            </td>

                            <td>
                                {{ $item->user->name ?? 'User tidak ditemukan' }}
                            </td>

                            <td>
                                <span class="badge badge-blue">
                                    {{ $item->jenis_penggalang_label }}
                                </span>
                            </td>

                            <td>
                                @if($item->status === 'pending')
                                    <span class="badge badge-yellow">
                                        Pending
                                    </span>
                                @elseif($item->status === 'approved')
                                    <span class="badge badge-green">
                                        Approved
                                    </span>
                                @else
                                    <span class="badge badge-red">
                                        Rejected
                                    </span>
                                @endif
                            </td>
                            <td>@if($item->verified)
                                <span class="badge badge-green">
                                    <i class="bi bi-check-circle-fill"></i>
                                    Terverifikasi
                                </span>
                            @else
                                    <span class="badge badge-red">
                                        <i class="bi bi-x-circle-fill"></i>
                                        Belum Diverifikasi
                                    </span>
                                @endif
                            </td>
                            <td class="text-muted-strong">
                                {{ $item->created_at->format('d M Y') }}
                            </td>

                            <td class="text-center">
                                <div class="action-group">
                                    <a href="{{ \App\Support\ReturnUrl::with(route('admin.penggalang_dana.show', $item)) }}" class="action-link link-blue">
                                        <i class="bi bi-eye"></i>
                                        Detail
                                    </a>

                                    <form action="{{ route('admin.penggalang_dana.destroy', $item) }}" method="POST"
                                        class="inline-form"
                                        onsubmit="return confirm('Yakin ingin menghapus penggalang dana ini?')">

                                        @csrf
                                        @include('admin.partials.return-to')
                                        @method('DELETE')

                                        <button type="submit" class="action-link link-red">
                                            <i class="bi bi-trash"></i>
                                            Hapus
                                        </button>
                                    </form>

                                </div>
                            </td>
                        </tr>

                    @empty

                        <tr>
                            <td colspan="8" class="empty-state text-center py-4">
                                <div class="empty-state-content">
                                    <i class="bi bi-people text-muted" style="font-size: 2rem;"></i>
                                    <p class="mt-2 text-muted fw-semibold">Belum ada data pengajuan penggalang dana.</p>
                                </div>
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="pagination-wrapper">
            <div class="pagination-info">
                Menampilkan <strong>{{ $penggalangDana->firstItem() ?? 0 }}</strong> - <strong>{{ $penggalangDana->lastItem() ?? 0 }}</strong> dari <strong>{{ $penggalangDana->total() }}</strong> penggalang dana
            </div>
            <div class="pagination-links">
                {{ $penggalangDana->links() }}
            </div>
        </div>

    </section>

@endsection