<?php

namespace App\Services;

use App\Models\Pembayaran;
use App\Models\FonnteMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class FonnteDonorAutomation
{
    /**
     * Process at most one message per scheduler tick to keep a conservative,
     * predictable sending pace and avoid bursts to the WhatsApp device.
     *
     * @return array{sent: bool, type: ?string, order_id: ?string}
     */
    public function processOne(): array
    {
        $sender = app(FonnteWhatsAppService::class);

        if (!$sender->isConfigured()) {
            Log::warning('Fonnte automation skipped: token is not configured.');
            return ['sent' => false, 'type' => null, 'order_id' => null];
        }

        $payment = $this->findDueReceipt() ?? $this->findDueFollowUp();

        if (!$payment) {
            return ['sent' => false, 'type' => null, 'order_id' => null];
        }

        $type = $payment->isSettled() ? 'receipt' : 'follow_up';
        $claimColumn = $type === 'receipt'
            ? 'whatsapp_receipt_attempted_at'
            : 'whatsapp_follow_up_attempted_at';

        // Claim before calling the provider. This is intentionally at-most-once:
        // an ambiguous network timeout must not trigger duplicate WhatsApp sends.
        $claimed = Pembayaran::query()
            ->whereKey($payment->getKey())
            ->where('transaction_status', $type === 'receipt' ? 'settlement' : 'pending')
            ->whereNull($claimColumn)
            ->update([$claimColumn => now()]);

        if (!$claimed) {
            return ['sent' => false, 'type' => null, 'order_id' => null];
        }

        $payment->refresh()->load(['donasi.campaign', 'donasi.user', 'paymentChannel.gateway', 'paymentGateway']);
        $donasi = $payment->donasi;

        // Re-check status, proof, and expiry immediately before sending.
        if (!$donasi || !$donasi->normalized_whatsapp_number) {
            return ['sent' => false, 'type' => $type, 'order_id' => $payment->order_id];
        }

        if ($type === 'follow_up') {
            if (!$payment->isFollowUpAvailable() || !$this->isDueFollowUp($payment)) {
                return ['sent' => false, 'type' => $type, 'order_id' => $payment->order_id];
            }

            if ($payment->isManualTransfer() && $this->hasUploadedManualTransferProof($payment)) {
                return ['sent' => false, 'type' => $type, 'order_id' => $payment->order_id];
            }
        } elseif (!$payment->isSettled()) {
            return ['sent' => false, 'type' => $type, 'order_id' => $payment->order_id];
        }

        $message = app(DonorWhatsAppMessage::class)->forDonation($donasi);

        if (!$message) {
            return ['sent' => false, 'type' => $type, 'order_id' => $payment->order_id];
        }

        try {
            $response = $sender->send($donasi->normalized_whatsapp_number, $message);
            $messageIds = array_map('strval', array_values(array_filter((array) ($response['id'] ?? []), 'is_scalar')));
            $sentAt = now();
            $payment->forceFill([
                'whatsapp_message_ids' => $messageIds,
                'whatsapp_delivery_status' => 'sent',
                'whatsapp_sent_at' => $sentAt,
            ])->save();

            foreach ($messageIds as $messageId) {
                FonnteMessage::query()->updateOrCreate(['message_id' => $messageId], [
                    'payment_id' => $payment->id,
                    'direction' => 'outbound',
                    'target' => $donasi->normalized_whatsapp_number,
                    'message' => $message,
                    'status' => 'sent',
                    'delivery_status' => 'sent',
                    'requested_at' => $sentAt,
                    'source' => 'send',
                ]);
            }

            Log::info('Fonnte donor message accepted by provider.', [
                'order_id' => $payment->order_id,
                'message_type' => $type,
            ]);

            return ['sent' => true, 'type' => $type, 'order_id' => $payment->order_id];
        } catch (\Throwable $exception) {
            // Do not log the recipient, message body, token, or raw provider response.
            Log::warning('Fonnte donor message attempt failed; no automatic retry to prevent duplicates.', [
                'order_id' => $payment->order_id,
                'message_type' => $type,
                'exception_class' => get_class($exception),
                'message' => $exception->getMessage(),
            ]);

            return ['sent' => false, 'type' => $type, 'order_id' => $payment->order_id];
        }
    }

    private function findDueReceipt(): ?Pembayaran
    {
        return Pembayaran::query()
            ->with(['donasi.campaign', 'donasi.user', 'paymentChannel.gateway', 'paymentGateway'])
            ->where('transaction_status', 'settlement')
            ->whereNull('whatsapp_receipt_attempted_at')
            ->whereHas('donasi', function ($query) {
                $query->whereNotNull('no_hp')->orWhereHas('user', fn ($user) => $user->whereNotNull('nomor'));
            })
            ->orderBy('id')
            ->first();
    }

    private function findDueFollowUp(): ?Pembayaran
    {
        $duePayment = null;

        Pembayaran::query()
            ->with(['donasi.campaign', 'donasi.user', 'paymentChannel.gateway', 'paymentGateway'])
            ->where('transaction_status', 'pending')
            ->whereNull('whatsapp_follow_up_attempted_at')
            ->whereHas('donasi', function ($query) {
                $query->whereNotNull('no_hp')->orWhereHas('user', fn ($user) => $user->whereNotNull('nomor'));
            })
            ->orderBy('id')
            ->chunkById(100, function ($payments) use (&$duePayment) {
                foreach ($payments as $payment) {
                    if ($this->isDueFollowUp($payment)) {
                        $duePayment = $payment;
                        return false;
                    }
                }

                return true;
            });

        return $duePayment;
    }

    /**
     * A manual transfer with an uploaded proof must not receive a payment
     * reminder while it is waiting for admin verification. Check both the
     * stored path and the physical file, including legacy public-disk proofs.
     */
    private function hasUploadedManualTransferProof(Pembayaran $payment): bool
    {
        $proofPath = $payment->bukti_transfer;

        if (blank($proofPath)) {
            return false;
        }

        foreach (['private', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($proofPath)) {
                return true;
            }
        }

        return false;
    }

    private function isDueFollowUp(Pembayaran $payment): bool
    {
        if (!$payment->isPending() || !$payment->donasi) {
            return false;
        }

        if ($payment->isManualTransfer()) {
            $hours = max(1, (int) config('services.fonnte.manual_followup_after_hours', 1));

            return !$this->hasUploadedManualTransferProof($payment)
                && $payment->created_at
                && $payment->created_at->lte(now()->subHours($hours));
        }

        $channelType = $payment->paymentChannel?->payment_type;

        if (!in_array($channelType, ['instant', 'va'], true)) {
            return false;
        }

        $expiresAt = $payment->payment_expires_at;

        // Never guess an expiry. Only remind when the gateway's actual expiry
        // has been persisted and the transaction is still unexpired.
        return $expiresAt !== null
            && now()->lt($expiresAt)
            && $expiresAt->lte(now()->addMinutes(30));
    }
}
