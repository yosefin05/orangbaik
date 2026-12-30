<?php

namespace App\Services;

use App\Models\Pembayaran;
use App\Models\PaymentGateway;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FlipSettlementSyncService
{
    /**
     * Synchronize settlement metadata for paid Flip PWF v3 transactions.
     * The payment lifecycle remains owned by the existing webhook.
     *
     * @return array{checked:int,updated:int,skipped:int,failed:int}
     */
    public function sync(): array
    {
        $stats = ['checked' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];

        Pembayaran::query()
            ->with(['donasi:id,nominal', 'paymentGateway', 'paymentChannel.gateway'])
            ->where('transaction_status', 'settlement')
            ->whereNotNull('transaction_id')
            ->where('gateway_response->flip_api_version', 'v3')
            ->whereNull('flip_settlement_at')
            ->where(function ($query) {
                $query->whereNull('flip_settlement_checked_at')
                    ->orWhere('flip_settlement_checked_at', '<=', now()->subMinutes(15));
            })
            ->where(function ($query) {
                $query->whereHas('paymentGateway', fn ($gateway) => $gateway->where('code', 'flip'))
                    ->orWhereHas('paymentChannel.gateway', fn ($gateway) => $gateway->where('code', 'flip'));
            })
            ->orderBy('id')
            ->chunkById(50, function ($payments) use (&$stats): void {
                foreach ($payments as $payment) {
                    $stats['checked']++;

                    try {
                        $result = $this->syncPayment($payment);

                        if ($result === true) {
                            $stats['updated']++;
                        } else {
                            $stats['skipped']++;
                        }
                    } catch (\Throwable $exception) {
                        $stats['failed']++;

                        Log::warning('Flip settlement synchronization failed.', [
                            'payment_id' => $payment->id,
                            'order_id' => $payment->order_id,
                            'exception_class' => get_class($exception),
                        ]);
                    }
                }
            });

        return $stats;
    }

    private function syncPayment(Pembayaran $payment): bool
    {
        $gateway = $payment->resolvedGateway();

        if (!$gateway instanceof PaymentGateway || $gateway->code !== 'flip') {
            return false;
        }

        $gatewayResponse = $payment->gateway_response ?? [];
        $mode = data_get($gatewayResponse, 'credential_mode') ?: $gateway->activeCredentialMode();

        // Direct API v3 settlement polling is supported only on staging/production.
        if (!in_array($mode, ['staging', 'production'], true)) {
            $payment->forceFill(['flip_settlement_checked_at' => now()])->saveQuietly();
            return false;
        }

        $apiKey = $gateway->getCredentialForMode('api_key', $mode);
        if (blank($apiKey)) {
            throw new \RuntimeException('Flip API key is not configured for the transaction credential mode.');
        }

        $linkId = (string) (data_get($gatewayResponse, 'link_id') ?: $payment->transaction_id);
        if ($linkId === '') {
            return false;
        }

        if ($mode === 'production') {
            $endpoint = 'https://bigflip.id/api/v3/pwf/' . rawurlencode($linkId) . '/payment';
        } else {
            $stagingBaseUrl = rtrim(trim((string) $gateway->getConfigValue('staging_base_url')), '/');
            $parts = parse_url($stagingBaseUrl);
            $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';

            if (
                blank($stagingBaseUrl) ||
                !is_array($parts) ||
                strtolower((string) ($parts['scheme'] ?? '')) !== 'https' ||
                blank($host) ||
                filter_var($host, FILTER_VALIDATE_IP) !== false ||
                in_array($host, ['localhost'], true) ||
                str_ends_with($host, '.local') ||
                str_ends_with($host, '.internal') ||
                (isset($parts['port']) && (int) $parts['port'] !== 443) ||
                isset($parts['user']) ||
                isset($parts['pass']) ||
                isset($parts['query']) ||
                isset($parts['fragment']) ||
                (isset($parts['path']) && $parts['path'] !== '')
            ) {
                throw new \RuntimeException('Flip staging base URL is invalid.');
            }

            $endpoint = $stagingBaseUrl . '/big_api/v3/pwf/' . rawurlencode($linkId) . '/payment';
        }

        $response = Http::connectTimeout(5)
            ->timeout(20)
            ->withBasicAuth($apiKey, '')
            ->acceptJson()
            ->get($endpoint, ['pagination' => 100, 'page' => 1]);

        if (!$response->successful()) {
            throw new \RuntimeException('Flip Get Payment V3 returned HTTP ' . $response->status() . '.');
        }

        $rows = $response->json('data');
        if (!is_array($rows)) {
            throw new \RuntimeException('Flip Get Payment V3 returned an unexpected response shape.');
        }

        // A local Orangbaik order must match Flip's merchant reference exactly.
        $providerPayment = collect($rows)->first(function ($row) use ($payment) {
            return is_array($row)
                && isset($row['reference_id'])
                && hash_equals((string) $payment->order_id, (string) $row['reference_id']);
        });

        if (!is_array($providerPayment)) {
            $payment->forceFill(['flip_settlement_checked_at' => now()])->saveQuietly();
            return false;
        }

        $expectedAmount = (int) ($payment->donasi?->nominal ?? 0);
        $providerAmount = filter_var($providerPayment['amount'] ?? null, FILTER_VALIDATE_INT);
        $uniqueCode = (int) data_get($gatewayResponse, 'unique_code', 0);

        if (
            $expectedAmount <= 0 ||
            $providerAmount === false ||
            !in_array((int) $providerAmount, [$expectedAmount, $expectedAmount + max(0, $uniqueCode)], true)
        ) {
            Log::warning('Flip settlement response did not match the stored donation amount.', [
                'payment_id' => $payment->id,
                'order_id' => $payment->order_id,
            ]);

            $payment->forceFill(['flip_settlement_checked_at' => now()])->saveQuietly();
            return false;
        }

        $settlementStatus = $providerPayment['settlement_status'] ?? null;
        if (!is_string($settlementStatus) || trim($settlementStatus) === '') {
            $payment->forceFill(['flip_settlement_checked_at' => now()])->saveQuietly();
            return false;
        }

        $updates = [
            'flip_settlement_status' => Str::limit(trim($settlementStatus), 50, ''),
            'flip_settlement_checked_at' => now(),
        ];

        $settlementDate = $providerPayment['settlement_date'] ?? null;
        if (is_string($settlementDate) && trim($settlementDate) !== '' && strtolower(trim($settlementDate)) !== 'null') {
            try {
                $updates['flip_settlement_at'] = Carbon::parse($settlementDate);
            } catch (\Throwable) {
                // Keep a previously verified date if Flip sends an unparseable value.
            }
        }

        $payment->forceFill($updates)->saveQuietly();

        return true;
    }
}
