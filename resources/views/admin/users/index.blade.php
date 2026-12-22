@extends('layouts.admin')

@section('page-title', 'User')

@section('content')

    <section class="ob-card ob-card-lg">

        <div class="card-topbar">
            <div>
                <h2>Data User</h2>
                <p class="card-subtitle">
                    Kelola pengguna dan status verifikasi email akun Orangbaik.id.
                </p>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if(session('info'))
            <div class="alert alert-info" role="status">{{ session('info') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif

        <div class="table-wrapper">
            <table class="data-table">

                <thead>
                    <tr>
                        <th>Foto</th>
                        <th>Nama</th>
                        <th>Email</th>
                        <th>Nomor</th>
                        <th>Jenis Kelamin</th>
                        <th>Role</th>
                        <th>Status Verifikasi</th>  <!-- TAMBAHAN -->
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>

                <tbody>

                    @forelse($users as $user)

                        <tr>
                            <td>
                                @if($user->foto_profil)
                                    <img src="{{ asset('storage/' . $user->foto_profil) }}" alt="{{ $user->name }}"
                                        class="table-avatar">
                                @else
                                    <div class="table-avatar table-avatar-placeholder">
                                        {{ strtoupper(substr($user->name, 0, 1)) }}
                                    </div>
                                @endif
                            </td>

                            <td>
                                <p class="cell-title">
                                    {{ $user->name }}
                                </p>
                            </td>

                            <td>
                                {{ $user->email }}
                            </td>

                            <td>
                                {{ $user->nomor ?? '-' }}
                            </td>

                            <td>
                                @if($user->jenis_kelamin === 'L')
                                    Laki-laki
                                @elseif($user->jenis_kelamin === 'P')
                                    Perempuan
                                @else
                                    -
                                @endif
                            </td>

                            <td>
                                <span class="badge {{ $user->role === 'admin' ? 'badge-red' : 'badge-blue' }}">
                                    {{ ucfirst($user->role) }}
                                </span>
                            </td>

                            <!-- STATUS VERIFIKASI -->
                            <td>
                                @if($user->email_verified_at)
                                    <span class="badge badge-green">
                                        <i class="bi bi-check-circle-fill"></i>
                                        Terverifikasi
                                    </span>
                                    <br>
                                    <small class="text-muted">
                                        {{ $user->email_verified_at->format('d/m/Y H:i') }}
                                    </small>
                                @else
                                    <span class="badge badge-warning">
                                        <i class="bi bi-clock-fill"></i>
                                        Pending
                                    </span>
                                @endif
                            </td>

                            <td class="text-center">
                                <div class="action-group action-group-center">
                                    @unless($user->hasVerifiedEmail())
                                        <form action="{{ route('admin.users.verify-email', $user) }}" method="POST" class="inline-form"
                                            onsubmit="return confirm('Verifikasi email untuk {{ addslashes($user->email) }} secara manual? Pastikan identitas/alamat email sudah diperiksa.')">
                                            @csrf
                                            @include('admin.partials.return-to')
                                            @method('PATCH')
                                            <button type="submit" class="action-link link-blue">
                                                <i class="bi bi-patch-check-fill"></i>
                                                Verifikasi
                                            </button>
                                        </form>
                                    @endunless
                                    <a href="{{ \App\Support\ReturnUrl::with(route('admin.users.edit', $user)) }}" class="action-link link-blue">
                                        <i class="bi bi-pencil-square"></i>
                                        Edit
                                    </a>
                                    <form action="{{ route('admin.users.destroy', $user) }}" method="POST" class="inline-form"
                                        onsubmit="return confirm('Yakin ingin menghapus user ini?')">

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
                                    <p class="mt-2 text-muted fw-semibold">Belum ada data user yang ditemukan.</p>
                                </div>
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>
        </div>

        <div class="pagination-wrapper">
            <div class="pagination-info">
                Menampilkan <strong>{{ $users->firstItem() ?? 0 }}</strong> - <strong>{{ $users->lastItem() ?? 0 }}</strong> dari <strong>{{ $users->total() }}</strong> user
            </div>
            <div class="pagination-links">
                {{ $users->links() }}
            </div>
        </div>

    </section>

@endsection