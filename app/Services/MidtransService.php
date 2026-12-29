<?php

namespace App\Services;

use Midtrans\Config;
use Midtrans\Snap;
use App\Models\Donasi;
use App\Models\Pembayaran;
use App\Models\PaymentChannel;
use App\Models\PaymentGateway;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class MidtransService
{
    /**
     * Parse an IDR amount without rounding fractional values. Midtrans may
     * encode whole rupiah as an integer or a decimal string ending in .00.
     */
    private function parseWholeRupiahAmount(mixed $value): ?int
    {
        if (!is_scalar($value)) {
            return null;
        }

        $amount = trim((string) $value);
        if (!preg_match('/^\\d+(?:\\.0+)?$/D', $amount)) {
            return null;
        }

        $whole = explode('.', $amount, 2)[0];
        $parsed = filter_var($whole, FILTER_VALIDATE_INT);

        return $parsed === false ? null : $parsed;
    }

    public function __construct()
    {
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    /**
     * Configure the SDK from the gateway attached to the selected payment channel.
     * Live mode is selected explicitly in the admin gateway configuration; staging can therefore use Live credentials when an admin intentionally selects them.
     */
    protected function configureGateway(?PaymentGateway $gateway): void
    {
        if (!$gateway) {
            throw new \RuntimeException('Gateway Midtrans tidak ditemukan.');
        }

        $mode = $gateway->activeCredentialMode();
        $serverKey = $gateway->getCredentialForMode('server_key', $mode);
        $clientKey = $gateway->getCredentialForMode('client_key', $mode);
        $isProduction = $mode === 'production';

        if (blank($serverKey) || blank($clientKey) || blank($gateway->getCredentialForMode('signature_secret_key', $mode))) {
            throw new \RuntimeException('Kredensial Midtrans belum lengkap. Lengkapi Server Key dan Client Key.');
        }

        Config::$serverKey = $serverKey;
        Config::$clientKey = $clientKey;
        Config::$isProduction = $isProduction;
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    /**
     * Membuat transaksi Midtrans dan mengembalikan Snap Token.
     * Jika payment channel memiliki channel_code, gunakan sebagai enabled_payments
     * agar donatur langsung diarahkan ke metode yang dipilih.
     */
    public function createTransaction(Donasi $donasi, Pembayaran $pembayaran, ?PaymentChannel $channel = null)
    {
        if (!$channel || $channel->gateway?->code !== 'midtrans') {
            throw new \RuntimeException('Channel pembayaran tidak terhubung ke gateway Midtrans.');
        }

        $this->configureGateway($channel->gateway);

        $params = [
            'transaction_details' => [
                'order_id'     => $pembayaran->order_id,
                'gross_amount' => (int) $donasi->nominal,
            ],
            'customer_details' => [
                'first_name' => $donasi->nama_donatur,
                'email'      => $donasi->email ?? 'customer@example.com',
                'phone'      => $donasi->no_hp ?? '08123456789',
            ],
            'item_details' => [
                [
                    'id'       => 'donasi-' . $donasi->id,
                    'price'    => (int) $donasi->nominal,
                    'quantity' => 1,
                    'name'     => 'Donasi untuk ' . $donasi->campaign->judul,
                ]
            ],
        ];

        // Jika channel code tersedia, batasi metode pembayaran ke channel yang dipilih
        // Ini memastikan donatur langsung melihat metode yang mereka pilih (QRIS, GoPay, dll.)
        if ($channel && $channel->channel_code) {
            $params['enabled_payments'] = [$channel->channel_code];
        }

        try {
            $snapToken = Snap::getSnapToken($params);

            // Simpan snap token ke pembayaran
            $pembayaran->update([
                'snap_token' => $snapToken,
                'gateway_response' => array_merge($pembayaran->gateway_response ?? [], [
                    'credential_mode' => $channel->gateway->activeCredentialMode(),
                ]),
            ]);

            return $snapToken;
        } catch (\Exception $e) {
            Log::error('Midtrans Snap Error', [
                'exception_class' => get_class($e),
                'order_id' => $pembayaran->order_id,
                'donasi_id' => $donasi->id,
            ]);
            throw new \Exception('Gagal membuat transaksi. Silakan coba lagi.');
        }
    }

    /**
     * Cek apakah Midtrans sudah dikonfigurasi (Server Key tersedia).
     */
    public function isConfigured(?PaymentGateway $gateway = null): bool
    {
        if (!$gateway) {
            return false;
        }

        $mode = $gateway->activeCredentialMode();

        return filled($gateway->getCredentialForMode('server_key', $mode))
            && filled($gateway->getCredentialForMode('client_key', $mode))
            && filled($gateway->getCredentialForMode('signature_secret_key', $mode));
    }

    /**
     * Menangani webhook dari Midtrans.
     * Idempotent: jika transaksi sudah settlement, langsung return true.
     */
    public function handleWebhook($payload)
    {
        $orderId       = $payload['order_id'] ?? null;
        $statusCode    = $payload['status_code'] ?? null;
        $grossAmount   = $payload['gross_amount'] ?? null;
        $signatureKey  = $payload['signature_key'] ?? null;

        // Pastikan data penting tersedia
        if (!$orderId || !$statusCode || !$grossAmount || !$signatureKey) {
            Log::warning('Midtrans webhook: data tidak lengkap', ['payload_keys' => array_keys($payload)]);
            return false;
        }

        /*
         * =====================================================
         * 1. CARI TRANSAKSI DAN GATEWAY PEMILIKNYA
         * =====================================================
         */
        $pembayaran = Pembayaran::with(['donasi', 'paymentChannel.gateway', 'paymentGateway'])
            ->where('order_id', $orderId)
            ->first();
        $transactionGateway = $pembayaran?->resolvedGateway();

        if (!$pembayaran || $transactionGateway?->code !== 'midtrans') {
            Log::warning('Midtrans webhook: pembayaran tidak ditemukan atau bukan milik Midtrans', ['order_id' => $orderId]);
            return false;
        }

        /*
         * =====================================================
         * 2. VERIFIKASI SIGNATURE DENGAN SIGNATURE SECRET KEY GATEWAY TERKAIT
         * =====================================================
         */
        $gateway = $transactionGateway;
        $credentialMode = data_get($pembayaran->gateway_response ?? [], 'credential_mode')
            ?: $gateway->activeCredentialMode();
        $signatureSecretKey = $gateway->getCredentialForMode('signature_secret_key', $credentialMode);

        if (blank($signatureSecretKey)) {
            Log::critical('Midtrans webhook ditolak: Signature Secret Key gateway belum dikonfigurasi.');
            return false;
        }

        $expectedSignature = hash('sha512', $orderId . $statusCode . $grossAmount . $signatureSecretKey);

        if (!hash_equals($expectedSignature, (string) $signatureKey)) {
            Log::warning('Midtrans webhook: signature tidak valid', ['order_id' => $orderId]);
            return false;
        }

        /*
         * =====================================================
         * 3. CEGAH ROLLBACK — STATUS SETTLEMENT TIDAK BOLEH MUNDUR
         * =====================================================
         */
        if (in_array($pembayaran->transaction_status, ['settlement', 'failed', 'expired', 'expire'], true)) {
            Log::info('Midtrans webhook: transaksi sudah berstatus terminal (idempotent skip)', ['order_id' => $orderId]);
            return true;
        }

        /*
         * =====================================================
         * 4. AMBIL DATA TRANSAKSI DARI PAYLOAD & MAP KE STATUS INTERNAL
         * =====================================================
         */
        $rawStatus   = $payload['transaction_status'] ?? null;
        $fraudStatus = $payload['fraud_status'] ?? null;
        $paymentType = $payload['payment_type'] ?? null;
        $transactionId = $payload['transaction_id'] ?? null;

        // Map status Midtrans ke 4 status internal: pending, settlement, failed, expired
        $internalStatus = match ($rawStatus) {
            'capture' => 'pending', // Keep capture pending until Midtrans confirms settlement.
            'settlement' => 'settlement',
            'pending'    => 'pending',
            'deny', 'cancel' => 'failed',
            'expire'     => 'expired',
            default      => null,
        };

        if ($internalStatus === null) {
            Log::warning('Midtrans webhook: status transaksi tidak dikenal', ['order_id' => $orderId, 'status' => $rawStatus]);
            return false;
        }

        /*
         * =====================================================
         * 4.5. VALIDASI INTEGRITAS AMOUNT
         * =====================================================
         */
        if ($internalStatus === 'settlement') {
            $expectedNominal = (int) ($pembayaran->donasi?->nominal ?? 0);
            $actualGrossAmount = $this->parseWholeRupiahAmount($grossAmount);

            if ($expectedNominal <= 0 || $actualGrossAmount === null || $actualGrossAmount !== $expectedNominal) {
                Log::error('Midtrans webhook: nominal tidak sesuai (Amount Integrity Mismatch)', [
                    'order_id'        => $orderId,
                    'expected_amount' => $expectedNominal,
                    'actual_amount'   => $actualGrossAmount,
                ]);
                return false;
            }
        }

        /*
         * =====================================================
         * 5. UPDATE PEMBAYARAN
         * =====================================================
         */
        // Persist only the minimum callback fields needed for reconciliation.
        // Never store the raw provider payload or its signature in gateway_response.
        $callbackAudit = [
            'status_code' => (string) $statusCode,
            'transaction_status' => (string) $rawStatus,
            'fraud_status' => $fraudStatus,
            'payment_type' => $paymentType,
            'transaction_id' => $transactionId,
            'gross_amount' => (string) $grossAmount,
            'received_at' => now()->toIso8601String(),
            'expiry_time' => $payload['expiry_time'] ?? null,
        ];

        $updateData = [
            'payment_type'       => $paymentType,
            'transaction_id'     => $transactionId,
            'transaction_status' => $internalStatus,
            'gateway_response'   => array_merge($pembayaran->gateway_response ?? [], [
                'last_midtrans_callback' => $callbackAudit,
            ]),
        ];

        if ($internalStatus === 'settlement') {
            $updateData['paid_at'] = now();
        }

        // Re-read under a row lock so concurrent/out-of-order callbacks cannot
        // overwrite a terminal state (especially settlement) with stale data.
        return DB::transaction(function () use (
            $pembayaran,
            $updateData,
            $orderId,
            $rawStatus,
            $paymentType,
            $transactionId,
            $callbackAudit
        ): bool {
            $locked = Pembayaran::whereKey($pembayaran->id)->lockForUpdate()->first();

            if (!$locked) {
                return false;
            }

            if (in_array($locked->transaction_status, ['settlement', 'failed', 'expired', 'expire'], true)) {
                Log::info('Midtrans webhook: concurrent callback ignored for terminal transaction', [
                    'order_id' => $orderId,
                    'current_status' => $locked->transaction_status,
                    'incoming_status' => $rawStatus,
                ]);

                return true;
            }

            // Preserve the latest internal metadata (credential mode, audit fields)
            // rather than overwriting it with a stale model snapshot.
            $updateData['gateway_response'] = array_merge(
                $locked->gateway_response ?? [],
                ['last_midtrans_callback' => $callbackAudit]
            );
            $locked->update($updateData);

            Log::info('Midtrans webhook berhasil diproses', [
                'order_id'        => $orderId,
                'raw_status'      => $rawStatus,
                'internal_status' => $updateData['transaction_status'],
                'payment_type'    => $paymentType,
                'transaction_id'  => $transactionId,
            ]);

            return true;
        });
    }
}