@extends('layouts.admin')

@section('page-title', 'Detail Donasi #' . $donasi->id)

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/donasi/show.css') }}">
@endpush

@section('content')
    @php
        $p  = $donasi->pembayaran;
        $st = $p?->transaction_status;

        [$badgeClass, $badgeLabel, $badgeIcon] = match ($st) {
            'settlement'                          => ['badge-green',  'Berhasil',       'bi-check-circle-fill'],
            'pending'                             => ['badge-yellow', 'Menunggu',       'bi-hourglass-split'],
            'expire', 'expired'                   => ['badge-gray',   'Kedaluwarsa',    'bi-clock-history'],
            'cancel', 'deny', 'failed', 'failure' => ['badge-red',    'Gagal',          'bi-x-circle-fill'],
            default                               => ['badge-gray',   'Belum ada data', 'bi-dash-circle'],
        };

        // Path di database belum cukup: pastikan file fisiknya benar-benar ada.
        $hasProof = $p && filled($p->bukti_transfer) && ($proofFileExists ?? false);
        $showProof = $p && ($p->isManualTransfer() || filled($p->bukti_transfer));
        $canVerify = $hasProof && $p->isManualTransfer() && $p->isPending();
        $canExpire = $p && $p->isManualTransfer() && $p->isPending();
        $paymentFollowUpExpired = $p?->isPending() && !$p->isFollowUpAvailable();
        $nominal   = 'Rp ' . number_format($donasi->nominal, 0, ',', '.');
    @endphp

    <div class="donasi-show">

        {{-- HEADER --}}
        <header class="page-header">
            <div>
                <h2>Detail Donasi #{{ $donasi->id }}</h2>
                <p>Periksa data donatur dan pembayaran sebelum mengambil tindakan.</p>
            </div>
        </header>

        {{-- ALERT --}}

        @if ($canVerify)
            <div class="alert alert-warning">
                <i class="bi bi-hourglass-split"></i>
                <strong>Menunggu verifikasi Anda.</strong>
                Cocokkan nominal di bukti transfer dengan {{ $nominal }}, lalu terima atau tolak pembayaran ini di bagian bawah halaman.
            </div>
        @endif

        @if ($paymentFollowUpExpired)
            <div class="alert alert-warning">
                <i class="bi bi-clock-history"></i>
                <strong>Batas pembayaran telah terlewati.</strong>
                Status gateway masih tercatat pending. Periksa dashboard payment gateway sebelum menghubungi donatur atau meminta pembayaran baru.
            </div>
        @endif

        <section class="ob-card detail-card">

            {{-- RINGKASAN --}}
            <div class="detail-meta">
                <div class="meta-item">
                    <span class="meta-label">Nominal</span>
                    <span class="meta-value meta-value-lg">{{ $nominal }}</span>
                </div>
                <div class="meta-item">
                    <span class="meta-label">Status</span>
                    <span class="meta-value">
                        <span class="badge {{ $badgeClass }}">
                            <i class="bi {{ $badgeIcon }}"></i> {{ $badgeLabel }}
                        </span>
                    </span>
                </div>
                <div class="meta-item">
                    <span class="meta-label">Tanggal Donasi</span>
                    <span class="meta-value">{{ $donasi->created_at->format('d/m/Y H:i') }} WIB</span>
                </div>
                <div class="meta-item">
                    <span class="meta-label">Tanggal Bayar</span>
                    <span class="meta-value">
                        @if ($p?->paid_at)
                            {{ $p->paid_at->format('d/m/Y H:i') }} WIB
                        @else
                            <span class="donasi-muted">Belum dibayar</span>
                        @endif
                    </span>
                </div>
            </div>

            {{-- DATA DONASI & DONATUR --}}
            <div class="detail-section">
                <h3><i class="bi bi-person-heart"></i> Data Donasi &amp; Donatur</h3>
                <div class="table-wrapper">
                    <table class="data-table data-table-kv">
                        <tr>
                            <th>Campaign</th>
                            <td>
                                <a href="{{ route('admin.campaign.show', $donasi->campaign_id) }}" class="link-blue">
                                    {{ $donasi->campaign->judul ?? '-' }}
                                </a>
                            </td>
                        </tr>
                        @if ($donasi->package)
                            <tr>
                                <th>Package</th>
                                <td>{{ $donasi->package->judul }} × {{ $donasi->package_quantity ?: 1 }}</td>
                            </tr>
                        @endif
                        @if ($donasi->pekurban->isNotEmpty())
                            <tr>
                                <th>Nama Pekurban</th>
                                <td>{{ $donasi->pekurban->pluck('nama_pekurban')->implode(', ') }}</td>
                            </tr>
                        @endif
                        <tr>
                            <th>Nama Donatur</th>
                            <td>
                                <strong>{{ $donasi->nama_donatur }}</strong>
                                @if ($donasi->is_anonim)
                                    <span class="badge badge-gray"><i class="bi bi-incognito"></i> Anonim di halaman publik</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <th>Email</th>
                            <td>{{ $donasi->email ?? '-' }}</td>
                        </tr>
                        <tr>
                            <th>No HP</th>
                            <td>
                                @if($donasi->donor_phone)
                                    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                                        <strong>{{ $donasi->donor_phone }}</strong>
                                        @if($donasi->whatsapp_url)
                                            <a href="{{ $donasi->whatsapp_url }}" target="_blank" rel="noopener noreferrer"
                                               class="btn-wa-action"
                                               style="background:#25D366; color:#fff; font-weight:600; padding:4px 12px; border-radius:6px; display:inline-flex; align-items:center; gap:6px; font-size:13px; text-decoration:none;"
                                               title="Buka WhatsApp untuk menghubungi donatur ({{ $donasi->normalized_whatsapp_number }})">
                                                <i class="bi bi-whatsapp"></i> Hubungi via WhatsApp
                                            </a>
                                        @else
                                            <span class="badge badge-gray text-muted" title="Format nomor tidak valid untuk WhatsApp">
                                                <i class="bi bi-exclamation-circle"></i> Format nomor tidak valid untuk WhatsApp
                                            </span>
                                        @endif
                                    </div>
                                @else
                                    <span class="donasi-muted">Tidak ada nomor HP terdaftar</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <th>Akun Pengguna</th>
                            <td>
                                @if ($donasi->user)
                                    {{ $donasi->user->name }} ({{ $donasi->user->email }})
                                @else
                                    <span class="donasi-muted">Tamu (tidak login)</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <th>Pesan &amp; Doa</th>
                            <td>{{ $donasi->pesan_doa ?: '-' }}</td>
                        </tr>
                    </table>
                </div>
            </div>

            {{-- PEMBAYARAN --}}
            <div class="detail-section">
                <h3><i class="bi bi-credit-card-2-front"></i> Informasi Pembayaran</h3>

                @if ($p)
                    <div class="table-wrapper">
                        <table class="data-table data-table-kv">
                            <tr>
                                <th>Metode</th>
                                <td>
                                    @if ($p->paymentChannel)
                                        <strong>{{ $p->paymentChannel->name }}</strong>
                                        <span class="badge badge-blue">{{ $p->paymentChannel->payment_type_label }}</span>
                                    @else
                                        {{ $p->payment_type ?? '-' }}
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <th>Payment Gateway</th>
                                <td>{{ $p->paymentChannel?->gateway?->name ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>Order ID</th>
                                <td><code class="donasi-code">{{ $p->order_id }}</code></td>
                            </tr>
                            <tr>
                                <th>ID Transaksi</th>
                                <td><code class="donasi-code">{{ $p->transaction_id ?? '-' }}</code></td>
                            </tr>
                            @if ($p->rejection_reason)
                                <tr>
                                    <th>Alasan Penolakan</th>
                                    <td class="donasi-danger">{{ $p->rejection_reason }}</td>
                                </tr>
                            @endif
                            @if ($p->payment_expires_at)
                                <tr>
                                    <th>Batas Waktu Payment Gateway</th>
                                    <td>{{ $p->payment_expires_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }} WIB</td>
                                </tr>
                            @endif
                            @if ($p->expired_at)
                                <tr>
                                    <th>Waktu Ditandai Kedaluwarsa</th>
                                    <td>{{ $p->expired_at->format('d/m/Y H:i') }} WIB</td>
                                </tr>
                            @endif
                            @if ($p->expiration_reason)
                                <tr>
                                    <th>Alasan Kedaluwarsa</th>
                                    <td>{{ $p->expiration_reason }}</td>
                                </tr>
                            @endif
                        </table>
                    </div>
                @else
                    <div class="alert alert-warning mb-0">
                        <i class="bi bi-exclamation-triangle"></i> Data pembayaran tidak ditemukan.
                    </div>
                @endif
            </div>

            {{-- RIWAYAT WHATSAPP --}}
            @php $waHistory = $p?->whatsappOutboundHistory() ?? collect(); @endphp
            <div class="detail-section">
                <h3><i class="bi bi-whatsapp"></i> Riwayat WhatsApp</h3>

                @if ($waHistory->isEmpty() && $p?->whatsapp_sent_at)
                    {{-- Dikirim sebelum riwayat per pesan disimpan. --}}
                    <span class="text-muted">Pernah dikirim {{ $p->whatsapp_sent_at->format('d/m/Y H:i') }} WIB, rincian per pesan tidak tersimpan.</span>
                @elseif ($waHistory->isEmpty())
                    <span class="badge badge-gray">Belum Terkirim</span>
                @else
                    <div class="table-wrapper">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Pesan</th>
                                    <th>Terkirim</th>
                                    <th>Dibaca</th>
                                    <th>Dibalas</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($waHistory as $wa)
                                    <tr>
                                        <td>
                                            {{ match ($wa->message_type) { 'follow_up' => 'Follow-up', 'receipt' => 'E-Kwitansi', default => 'Pesan WhatsApp' } }}
                                            @if ($wa->delivery_status === 'failed')
                                                <span class="badge badge-red">Gagal</span>
                                            @endif
                                        </td>
                                        @foreach ([$wa->requested_at, $wa->read_at, $wa->replied_at] as $waTime)
                                            <td>{{ $waTime ? $waTime->format('d/m/Y H:i') . ' WIB' : '-' }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- BUKTI TRANSFER --}}
            @if ($showProof)
                <div class="detail-section">
                    <h3><i class="bi bi-receipt"></i> Bukti Transfer</h3>

                    @if (filled($p->bukti_transfer))
                        @if (!($proofFileExists ?? false))
                            <div class="alert alert-warning mb-0">
                                <i class="bi bi-exclamation-triangle"></i>
                                Path bukti tercatat, tetapi file fisiknya tidak ditemukan di penyimpanan.
                                Jangan verifikasi pembayaran ini sebelum file berhasil dipulihkan dan diperiksa.
                            </div>
                        @else
                            @php
                                $proofUrl = route('donasi.bayar.bukti_transfer', $p->id);
                                $proofExtension = strtolower(pathinfo($p->bukti_transfer, PATHINFO_EXTENSION));
                            @endphp

                            @if (str_starts_with((string) ($proofMimeType ?? ''), 'image/')
                                && !in_array(strtolower((string) $proofMimeType), ['image/heic', 'image/heif'], true))
                                <a href="{{ $proofUrl }}" target="_blank" rel="noopener noreferrer"
                                   class="donasi-proof" aria-label="Buka bukti transfer ukuran asli">
                                    <img src="{{ $proofUrl }}" alt="Bukti Transfer" loading="eager" decoding="async">
                                </a>
                                <p class="donasi-proof-hint">Pratinjau menampilkan seluruh gambar tanpa memotongnya. Klik gambar untuk membuka file asli.</p>
                            @elseif (in_array($proofExtension, ['heic', 'heif'], true)
                                || in_array(strtolower((string) ($proofMimeType ?? '')), ['image/heic', 'image/heif'], true))
                                <div class="donasi-proof-file">
                                    <i class="bi bi-file-earmark-image"></i>
                                    <div>
                                        <strong>Bukti transfer gambar {{ strtoupper($proofExtension) }}</strong>
                                        <p>File tersimpan, tetapi pratinjau format ini bergantung pada dukungan browser/perangkat.</p>
                                        <a href="{{ $proofUrl }}" target="_blank" rel="noopener noreferrer">Buka file asli</a>
                                    </div>
                                </div>
                            @elseif ($proofExtension === 'pdf')
                                <div class="donasi-proof-file">
                                    <i class="bi bi-file-earmark-pdf"></i>
                                    <div>
                                        <strong>Bukti transfer PDF</strong>
                                        <p>Buka dokumen asli untuk memeriksa seluruh halaman.</p>
                                        <a href="{{ $proofUrl }}" target="_blank" rel="noopener noreferrer">Lihat atau unduh PDF</a>
                                    </div>
                                </div>
                            @else
                                <div class="alert alert-warning mb-0">
                                    <i class="bi bi-exclamation-triangle"></i>
                                    Ekstensi file bukti tidak dikenali. Jangan verifikasi sebelum file diperiksa secara manual.
                                    <a href="{{ $proofUrl }}" target="_blank" rel="noopener noreferrer">Coba buka file asli</a>
                                </div>
                            @endif
                        @endif
                    @else
                        <div class="alert alert-info mb-0">
                            <i class="bi bi-info-circle"></i> Donatur belum mengunggah bukti transfer.
                        </div>
                    @endif
                </div>
            @endif

            {{-- AKSI --}}
            <div class="form-actions">
                @if ($canExpire)
                    <button type="button" class="btn-outline" data-dialog-open="dialogExpire" style="border-color:#dc3545; color:#dc3545;">
                        <i class="bi bi-calendar-x"></i> Tandai Kedaluwarsa
                    </button>
                @endif
                @if ($canVerify)
                    <button type="button" class="btn-primary" data-dialog-open="dialogApprove">
                        <i class="bi bi-check-circle-fill"></i> Terima Pembayaran
                    </button>
                    <button type="button" class="btn-danger" data-dialog-open="dialogReject">
                        <i class="bi bi-x-circle"></i> Tolak
                    </button>
                @endif

                <div class="form-actions-end">
                    @if($donasi->whatsapp_url)
                        <form action="{{ route('admin.donasi.whatsapp.send', $donasi->id) }}" method="POST" style="display:inline;">
                            @csrf
                            <button type="submit" class="btn-outline" style="border-color:#25D366; color:#16a34a;"
                                    title="Kirim {{ $p?->transaction_status === 'pending' ? 'follow-up pembayaran' : 'e-kwitansi' }} melalui Fonnte">
                                <i class="bi bi-whatsapp"></i>
                                {{ $p?->transaction_status === 'pending' ? 'Kirim Follow-up' : 'Kirim E-Kwitansi' }}
                            </button>
                        </form>
                    @endif
                    @if($donasi->pembayaran && in_array($donasi->pembayaran->transaction_status, ['settlement', 'capture']))
                        <a href="{{ route('riwayat-donasi.kwitansi', $donasi->id) }}" target="_blank" class="btn-outline"
                           title="Lihat / Cetak E-Kwitansi Resmi">
                            <i class="bi bi-receipt"></i> E-Kwitansi
                        </a>
                    @endif
                    <a href="{{ \App\Support\ReturnUrl::back(route('admin.donasi.index')) }}" class="btn-secondary">
                        <i class="bi bi-arrow-left"></i> Kembali
                    </a>
                </div>
            </div>

        </section>
    </div>

    {{-- DIALOG TERIMA & TOLAK --}}
    @if ($canVerify)
        <dialog id="dialogApprove" class="donasi-dialog">
            <form action="{{ route('admin.donasi.approve-manual', $donasi->id) }}" method="POST" data-once>
                @csrf
                @include('admin.partials.return-to')
                @method('PATCH')
                <div class="donasi-dialog-body">
                    <div class="donasi-dialog-icon is-success"><i class="bi bi-check-circle-fill"></i></div>
                    <h3>Terima pembayaran ini?</h3>
                    <p>
                        Donasi <strong>{{ $nominal }}</strong> dari <strong>{{ $donasi->nama_donatur }}</strong>
                        akan ditandai berhasil. Pastikan dana sudah benar-benar masuk ke rekening.
                    </p>
                </div>
                <div class="donasi-dialog-footer">
                    <button type="button" class="btn-secondary" data-dialog-close>Batal</button>
                    <button type="submit" class="btn-primary">
                        <i class="bi bi-check-circle-fill"></i> Ya, Terima
                    </button>
                </div>
            </form>
        </dialog>

        <dialog id="dialogReject" class="donasi-dialog">
            <form action="{{ route('admin.donasi.reject-manual', $donasi->id) }}" method="POST" data-once>
                @csrf
                @include('admin.partials.return-to')
                @method('PATCH')
                <div class="donasi-dialog-body">
                    <div class="donasi-dialog-icon is-danger"><i class="bi bi-x-circle-fill"></i></div>
                    <h3>Tolak pembayaran ini?</h3>
                    <p>Tulis alasan penolakan agar donatur tahu apa yang perlu diperbaiki.</p>

                    <div class="donasi-dialog-field">
                        <label for="rejection_reason">Alasan Penolakan</label>
                        <textarea name="rejection_reason" id="rejection_reason" rows="3" required
                                  placeholder="Contoh: Bukti transfer buram / nominal tidak sesuai / dana belum masuk.">{{ old('rejection_reason') }}</textarea>
                        @error('rejection_reason')
                            <span class="donasi-field-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
                <div class="donasi-dialog-footer">
                    <button type="button" class="btn-secondary" data-dialog-close>Batal</button>
                    <button type="submit" class="btn-danger">
                        <i class="bi bi-x-circle"></i> Tolak Pembayaran
                    </button>
                </div>
            </form>
        </dialog>
    @endif

    @if ($canExpire)
            <dialog id="dialogExpire" class="donasi-dialog">
                <form action="{{ route('admin.donasi.expire-manual', $donasi->id) }}" method="POST" data-once>
                    @csrf
                    @include('admin.partials.return-to')
                    @method('PATCH')
                    <div class="donasi-dialog-body">
                        <div class="donasi-dialog-icon is-danger"><i class="bi bi-calendar-x"></i></div>
                        <h3>Kedaluwarsakan transaksi ini?</h3>
                        <p>
                            Transaksi transfer manual dari <strong>{{ $donasi->nama_donatur }}</strong>
                            akan ditandai kedaluwarsa dan tidak dapat dilanjutkan. Pastikan kamu sudah menghubungi donatur
                            dan memberi waktu yang cukup untuk merespons.
                        </p>
                        <div class="donasi-dialog-field">
                            <label for="expiration_reason">Catatan tindak lanjut (opsional)</label>
                            <textarea name="expiration_reason" id="expiration_reason" rows="3" maxlength="500"
                                      placeholder="Contoh: Sudah dihubungi melalui WhatsApp pada 23/11/2026, belum ada respons.">{{ old('expiration_reason', 'Donatur tidak merespons setelah tindak lanjut admin.') }}</textarea>
                            @error('expiration_reason')
                                <span class="donasi-field-error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                    <div class="donasi-dialog-footer">
                        <button type="button" class="btn-secondary" data-dialog-close>Batal</button>
                        <button type="submit" class="btn-danger">
                            <i class="bi bi-calendar-x"></i> Ya, Kedaluwarsakan
                        </button>
                    </div>
                </form>
            </dialog>
        @endif

        <script data-live-script>
            (function () {
                document.querySelectorAll('[data-dialog-open]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var dlg = document.getElementById(btn.dataset.dialogOpen);
                        if (dlg) dlg.showModal();
                    });
                });

                document.querySelectorAll('[data-dialog-close]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        btn.closest('dialog').close();
                    });
                });

                document.querySelectorAll('dialog.donasi-dialog').forEach(function (dlg) {
                    dlg.addEventListener('click', function (e) {
                        if (e.target === dlg) dlg.close();
                    });
                });

                document.querySelectorAll('form[data-once]').forEach(function (form) {
                    form.addEventListener('submit', function () {
                        form.querySelectorAll('button[type="submit"]').forEach(function (b) {
                            b.disabled = true;
                        });
                    });
                });

                @if ($errors->has('rejection_reason'))
                    document.getElementById('dialogReject')?.showModal();
                @endif
                @if ($errors->has('expiration_reason'))
                    document.getElementById('dialogExpire')?.showModal();
                @endif
            })();
        </script>
@endsection