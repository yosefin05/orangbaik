<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Pembayaran extends Model
{
    protected $table = 'pembayaran';

    protected $fillable = [
        'donasi_id',
        'payment_channel_id',
        'payment_gateway_id',
        'payment_token',
        'order_id',
        'snap_token',
        'payment_type',
        'transaction_id',
        'transaction_status',
        'gateway_response',
        'bukti_transfer',
        'rejection_reason',
        'paid_at',
        'expired_at',
        'expired_by',
        'expiration_reason',
        'whatsapp_follow_up_attempted_at',
        'whatsapp_receipt_attempted_at',
        'whatsapp_message_ids',
        'whatsapp_delivery_status',
        'whatsapp_delivery_state',
        'whatsapp_sent_at',
        'whatsapp_delivered_at',
        'whatsapp_read_at',
        'whatsapp_replied_at',
        'whatsapp_followed_up_at',
        'whatsapp_followed_up_by',
        'flip_settlement_status',
        'flip_settlement_at',
        'flip_settlement_checked_at',
        'flip_transaction_fee',
        'flip_net_amount',
        'flip_reference_id',
        'flip_payment_transaction_id',
        'funds_received_at',
        'funds_received_by',
    ];

    protected $casts = [
        'gateway_response' => 'array',
        'paid_at'          => 'datetime',
        'expired_at'       => 'datetime',
        'whatsapp_follow_up_attempted_at' => 'datetime',
        'whatsapp_receipt_attempted_at' => 'datetime',
        'whatsapp_message_ids' => 'array',
        'whatsapp_sent_at' => 'datetime',
        'whatsapp_delivered_at' => 'datetime',
        'whatsapp_read_at' => 'datetime',
        'whatsapp_replied_at' => 'datetime',
        'whatsapp_followed_up_at' => 'datetime',
        'flip_settlement_at' => 'datetime',
        'flip_settlement_checked_at' => 'datetime',
        'funds_received_at' => 'datetime',
    ];

    /**
     * Donasi yang terkait dengan pembayaran ini.
     */
    public function donasi()
    {
        return $this->belongsTo(Donasi::class);
    }

    /** Pesan WhatsApp Fonnte yang terhubung tepat ke pembayaran ini. */
    public function fonnteMessages()
    {
        return $this->hasMany(FonnteMessage::class, 'payment_id');
    }

    /**
     * Pesan keluar milik pembayaran ini, urut dari yang paling lama.
     * Baris "stateid:..." adalah kunci internal webhook, bukan pesan.
     */
    public function whatsappOutboundHistory(): \Illuminate\Support\Collection
    {
        return $this->fonnteMessages
            ->where('direction', 'outbound')
            ->reject(fn ($message) => str_starts_with((string) $message->message_id, 'stateid:'))
            ->sortBy(fn ($message) => sprintf('%020d-%020d', $message->requested_at?->timestamp ?? 0, $message->id))
            ->values();
    }

    /**
     * Catat satu kali pengiriman tanpa mengubah riwayat pesan sebelumnya.
     *
     * @param array<int, string> $messageIds ID dari respons Fonnte untuk pengiriman ini saja.
     */
    public function recordWhatsappSend(array $messageIds, string $target, string $message): void
    {
        $sentAt = now();
        $knownIds = array_map('strval', (array) $this->whatsapp_message_ids);

        $this->forceFill([
            'whatsapp_message_ids' => array_values(array_unique([...$knownIds, ...$messageIds])),
            'whatsapp_delivery_status' => 'sent',
            'whatsapp_delivery_state' => null,
            'whatsapp_sent_at' => $sentAt,
            'whatsapp_delivered_at' => null,
            'whatsapp_read_at' => null,
            'whatsapp_replied_at' => null,
        ])->save();

        foreach ($messageIds as $messageId) {
            $row = FonnteMessage::query()->firstOrNew(['message_id' => $messageId]);
            $row->fill([
                'payment_id' => $this->id,
                'direction' => 'outbound',
                'target' => $target,
                'message' => $message,
                'message_type' => $this->isSettled() ? 'receipt' : 'follow_up',
                'requested_at' => $sentAt,
                'source' => 'send',
            ]);
            // Webhook bisa tiba lebih dulu; status yang sudah maju dipertahankan.
            if (in_array($row->delivery_status, [null, 'unknown'], true)) {
                $row->fill(['status' => 'sent', 'delivery_status' => 'sent']);
            }
            $row->save();
        }

        $this->unsetRelation('fonnteMessages');
    }

    /**
     * Payment channel yang digunakan donatur.
     */
    public function paymentChannel()
    {
        return $this->belongsTo(PaymentChannel::class);
    }

    /** Gateway yang dipakai saat transaksi dibuat; tidak berubah saat routing metode diubah. */
    public function paymentGateway()
    {
        return $this->belongsTo(PaymentGateway::class, 'payment_gateway_id');
    }

    public function resolvedGateway(): ?PaymentGateway
    {
        return $this->paymentGateway ?? $this->paymentChannel?->gateway;
    }

    /**
     * Label status pembayaran untuk tampilan ke donatur.
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->transaction_status) {
            'settlement' => 'Berhasil',
            'pending'    => 'Menunggu Pembayaran',
            'failed'     => 'Gagal',
            'expired'    => 'Kedaluwarsa',
            'expire'     => 'Kedaluwarsa',
            default      => ucfirst($this->transaction_status ?? 'Tidak Diketahui'),
        };
    }

    /**
     * CSS class untuk badge status.
     */
    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->transaction_status) {
            'settlement' => 'badge-success',
            'pending'    => 'badge-warning',
            'failed'     => 'badge-danger',
            'expired',
            'expire'     => 'badge-secondary',
            default      => 'badge-secondary',
        };
    }

    /**
     * Apakah pembayaran ini adalah transfer manual.
     */
    public function isManualTransfer(): bool
    {
        return $this->resolvedGateway()?->code === 'manual';
    }

    /**
     * Apakah pembayaran sudah lunas (settlement).
     */
    public function isSettled(): bool
    {
        return $this->transaction_status === 'settlement';
    }

    /**
     * Apakah pembayaran masih pending.
     */
    public function isPending(): bool
    {
        return $this->transaction_status === 'pending';
    }

    /**
     * Waktu kedaluwarsa pembayaran yang dikirim oleh payment gateway.
     *
     * Flip menyertakan expired_date saat membuat bill, sedangkan Midtrans
     * menyertakan expiry_time pada notifikasi transaksi. Metadata ini
     * disimpan di gateway_response agar tidak memerlukan perubahan skema.
     */
    public function getPaymentExpiresAtAttribute(): ?Carbon
    {
        $response = $this->gateway_response ?? [];

        $expiresAt = data_get($response, 'payment_expires_at')
            ?? data_get($response, 'expiry_time')
            ?? data_get($response, 'expired_date')
            ?? data_get($response, 'expired_at')
            ?? data_get($response, 'expires_at')
            ?? data_get($response, 'bill_payment.expired_date')
            ?? data_get($response, 'last_midtrans_callback.expiry_time');

        if (blank($expiresAt)) {
            return null;
        }

        try {
            return Carbon::parse($expiresAt);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Follow-up pembayaran hanya tersedia selama status masih pending
     * dan batas waktu gateway (jika tersedia) belum terlewati.
     *
     * Campaign yang telah berakhir tidak membatalkan transaksi gateway
     * yang masih berlaku.
     */
    public function isFollowUpAvailable(): bool
    {
        if (!$this->isPending()) {
            return false;
        }

        $expiresAt = $this->payment_expires_at;

        return $expiresAt === null || now()->lt($expiresAt);
    }

    /**
     * Apakah pembayaran masih dapat dilanjutkan oleh donatur.
     */
    public function isResumable(): bool
    {
        return $this->isFollowUpAvailable();
    }

    /**
     * Cek apakah request guest memiliki token yang valid untuk mengakses pembayaran ini.
     * Digunakan di instruksi dan upload bukti untuk mencegah IDOR pada guest donation.
     *
     * @param  string|null  $token  Token dari query string
     * @return bool
     */
    public function isValidGuestToken(?string $token): bool
    {
        if (empty($token) || empty($this->payment_token)) {
            return false;
        }
        return hash_equals($this->payment_token, $token);
    }
}