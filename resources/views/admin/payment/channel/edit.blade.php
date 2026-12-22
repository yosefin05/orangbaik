@extends('layouts.admin')

@section('page-title', 'Edit Rekening Transfer Manual')

@section('content')
@include('admin.partials.payment-tabs')

    <section class="page-header">
        <div>
            <h2>Edit Payment Channel</h2>
            <p>Perbarui detail rekening <strong>{{ $channel->name }}</strong>.</p>
        </div>
        <a href="{{ route('admin.payment.channel.index') }}" class="btn btn-outline">
            <i class="bi bi-arrow-left"></i>
            Kembali
        </a>
    </section>

    @if ($channel->hasTransactions())
        <div class="alert alert-warning" style="margin-bottom:1.25rem;">
            <i class="bi bi-exclamation-triangle"></i>
            Channel ini sudah pernah digunakan dalam transaksi.
            Perubahan konfigurasi <strong>tidak akan mempengaruhi</strong> histori transaksi yang sudah ada.
        </div>
    @endif

    <div class="form-card">
        <form action="{{ route('admin.payment.channel.update', $channel) }}" method="POST" id="channel-form">
            @csrf
            @include('admin.partials.return-to')
            @method('PUT')

            <div class="form-grid">

                {{-- Payment Method Name --}}
                <div class="form-group form-group--full">
                    <label for="name" class="form-label">
                        Nama Metode Pembayaran <span class="required">*</span>
                    </label>
                    <input
                        type="text"
                        id="name"
                        name="name"
                        class="form-control @error('name') is-invalid @enderror"
                        value="{{ old('name', $channel->name) }}"
                        placeholder="Contoh: QRIS, GoPay, Bank BCA"
                        required>
                    @error('name')
                        <span class="invalid-feedback">{{ $message }}</span>
                    @enderror
                </div>

                <input type="hidden" name="payment_gateway_id" value="{{ $channel->payment_gateway_id }}">
                <input type="hidden" name="payment_type" value="transfer">

                {{-- Channel Code --}}
                <div class="form-group">
                    <label for="channel_code" class="form-label">
                        Kode internal rekening <span class="required">*</span>
                    </label>
                    <input
                        type="text"
                        id="channel_code"
                        name="channel_code"
                        class="form-control @error('channel_code') is-invalid @enderror"
                        value="{{ old('channel_code', $channel->channel_code) }}"
                        placeholder="Contoh: BSI-UTAMA"
                        required>
                    <small class="form-hint">Kode internal untuk membedakan rekening. Tidak ditampilkan sebagai nomor rekening kepada donatur.</small>
                    @error('channel_code')
                        <span class="invalid-feedback">{{ $message }}</span>
                    @enderror
                </div>

                {{-- Account Name --}}
                <div class="form-group">
                    <label for="account_name" class="form-label">Nama pemilik rekening</label>
                    <input
                        type="text"
                        id="account_name"
                        name="account_name"
                        class="form-control @error('account_name') is-invalid @enderror"
                        value="{{ old('account_name', $channel->account_name) }}"
                        placeholder="Contoh: OrangBaik" required>
                    @error('account_name')
                        <span class="invalid-feedback">{{ $message }}</span>
                    @enderror
                </div>

                {{-- Account Number --}}
                <div class="form-group">
                    <label for="account_number" class="form-label">Nomor Rekening</label>
                    <input
                        type="text"
                        id="account_number"
                        name="account_number"
                        class="form-control @error('account_number') is-invalid @enderror"
                        value="{{ old('account_number', $channel->account_number) }}"
                        placeholder="Contoh: 1234567890" required>
                    <small class="form-hint">Wajib diisi untuk transfer manual.</small>
                    @error('account_number')
                        <span class="invalid-feedback">{{ $message }}</span>
                    @enderror
                </div>

                {{-- Sort Order --}}
                <div class="form-group">
                    <label for="sort_order" class="form-label">Urutan Tampilan</label>
                    <input
                        type="number"
                        id="sort_order"
                        name="sort_order"
                        class="form-control @error('sort_order') is-invalid @enderror"
                        value="{{ old('sort_order', $channel->sort_order) }}"
                        min="0">
                    <small class="form-hint">Semakin kecil, semakin atas posisinya.</small>
                    @error('sort_order')
                        <span class="invalid-feedback">{{ $message }}</span>
                    @enderror
                </div>

                {{-- Status --}}
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <div class="toggle-field">
                        <label class="toggle-switch">
                            <input
                                type="checkbox"
                                id="is_active"
                                name="is_active"
                                value="1"
                                {{ old('is_active', $channel->is_active) ? 'checked' : '' }}>
                            <span class="toggle-track"></span>
                        </label>
                        <span class="toggle-label" id="status-label">
                            {{ $channel->is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                </div>

            </div>

            {{-- Actions --}}
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg"></i>
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>

    {{-- Danger Zone --}}
    <div class="danger-zone">
        <div class="danger-zone__title">
            <i class="bi bi-exclamation-octagon"></i>
            Danger Zone
        </div>
        <div class="danger-zone__body">
            <div>
                <strong>{{ $channel->hasTransactions() ? 'Nonaktifkan Channel' : 'Hapus Channel' }}</strong>
                <p>
                    @if ($channel->hasTransactions())
                        Channel ini sudah pernah digunakan dalam transaksi. Menghapus permanen tidak diizinkan untuk menjaga histori. Channel akan dinonaktifkan.
                    @else
                        Channel ini belum pernah digunakan. Menghapus channel ini bersifat permanen.
                    @endif
                </p>
            </div>
            <form action="{{ route('admin.payment.channel.destroy', $channel) }}"
                method="POST"
                onsubmit="return confirm('{{ $channel->hasTransactions() ? 'Nonaktifkan channel ' . $channel->name . '?' : 'Hapus permanen channel ' . $channel->name . '? Tindakan ini tidak dapat dibatalkan.' }}')">
                @csrf
                @include('admin.partials.return-to')
                @method('DELETE')
                <button type="submit" class="btn btn-danger btn-sm">
                    <i class="bi bi-{{ $channel->hasTransactions() ? 'eye-slash' : 'trash' }}"></i>
                    {{ $channel->hasTransactions() ? 'Nonaktifkan' : 'Hapus Permanen' }}
                </button>
            </form>
        </div>
    </div>

@endsection

@push('styles')
<style>
    .page-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        margin-bottom: 1.5rem;
        gap: 1rem;
    }
    .page-header h2 {
        font-size: 1.25rem;
        font-weight: 700;
        margin: 0 0 0.25rem;
    }
    .page-header p {
        margin: 0;
        color: #6b7280;
        font-size: 0.875rem;
    }

    .form-card {
        background: #fff;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        padding: 1.75rem;
        margin-bottom: 1.5rem;
    }
    .form-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1.25rem;
        margin-bottom: 1.5rem;
    }
    @media (max-width: 640px) {
        .form-grid { grid-template-columns: 1fr; }
    }
    .form-group { display: flex; flex-direction: column; gap: 0.375rem; }
    .form-group--full { grid-column: 1 / -1; }
    .form-label { font-size: 0.875rem; font-weight: 600; color: #374151; }
    .required { color: #dc2626; }
    .form-control {
        padding: 0.625rem 0.875rem;
        border: 1.5px solid #d1d5db;
        border-radius: 8px;
        font-size: 0.875rem;
        color: #111827;
        transition: border-color 0.15s;
        background: #fff;
        width: 100%;
        box-sizing: border-box;
    }
    .form-control:focus {
        outline: none;
        border-color: #3b82f6;
        box-shadow: 0 0 0 3px rgba(59,130,246,0.1);
    }
    .form-control.is-invalid { border-color: #dc2626; }
    .invalid-feedback { color: #dc2626; font-size: 0.8125rem; }
    .form-hint { color: #6b7280; font-size: 0.8rem; }

    .toggle-field { display: flex; align-items: center; gap: 0.75rem; height: 38px; }
    .toggle-switch { position: relative; display: inline-block; width: 44px; height: 24px; flex-shrink: 0; }
    .toggle-switch input { opacity: 0; width: 0; height: 0; }
    .toggle-track {
        position: absolute; inset: 0;
        background: #d1d5db;
        border-radius: 24px;
        cursor: pointer;
        transition: background 0.2s;
    }
    .toggle-track::before {
        content: '';
        position: absolute;
        width: 18px; height: 18px;
        left: 3px; top: 3px;
        background: #fff;
        border-radius: 50%;
        transition: transform 0.2s;
    }
    input:checked + .toggle-track { background: #16a34a; }
    input:checked + .toggle-track::before { transform: translateX(20px); }
    .toggle-label { font-size: 0.875rem; font-weight: 500; color: #374151; }

    .form-actions {
        display: flex;
        justify-content: flex-end;
        gap: 0.75rem;
        padding-top: 1.25rem;
        border-top: 1px solid #f3f4f6;
    }

    .danger-zone {
        background: #fff;
        border: 1.5px solid #fecaca;
        border-radius: 12px;
        overflow: hidden;
    }
    .danger-zone__title {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.75rem 1.25rem;
        background: #fff5f5;
        border-bottom: 1px solid #fecaca;
        font-size: 0.875rem;
        font-weight: 700;
        color: #dc2626;
    }
    .danger-zone__body {
        padding: 1.25rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1.5rem;
    }
    .danger-zone__body strong {
        display: block;
        font-size: 0.875rem;
        margin-bottom: 0.25rem;
        color: #111827;
    }
    .danger-zone__body p {
        margin: 0;
        font-size: 0.8125rem;
        color: #6b7280;
    }
    .btn-danger {
        background: #dc2626;
        color: #fff;
        border: none;
    }
    .btn-danger:hover { background: #b91c1c; }
</style>
@endpush

@push('scripts')
<script>
    const toggle = document.getElementById('is_active');
    const label  = document.getElementById('status-label');
    if (toggle && label) {
        toggle.addEventListener('change', function () {
            label.textContent = this.checked ? 'Aktif' : 'Nonaktif';
        });
    }
</script>
@endpush
