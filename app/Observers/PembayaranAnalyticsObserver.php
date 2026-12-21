<?php

namespace App\Observers;

use App\Models\AnalyticsEvent;
use App\Models\Pembayaran;
use App\Services\Analytics\AnalyticsRecorder;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Event pembayaran dicatat dari perubahan state yang SUDAH tersimpan di server,
 * sehingga service/webhook pembayaran tidak perlu diubah dan browser tidak bisa memalsukannya.
 * Dedup: unique(event_type, pembayaran_id) => webhook retry tidak menggandakan hitungan.
 */
class PembayaranAnalyticsObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private readonly AnalyticsRecorder $recorder)
    {
    }

    public function created(Pembayaran $pembayaran): void
    {
        $this->safely(function () use ($pembayaran) {
            if (! $this->fromAdmin()) {
                $this->emit(AnalyticsEvent::CHECKOUT_STARTED, $pembayaran, $this->recorder->existingIdentity(request()));
            }
            if ($pembayaran->transaction_status === 'settlement') {
                $this->emitConfirmed($pembayaran);
            }
        });
    }

    public function updated(Pembayaran $pembayaran): void
    {
        $this->safely(function () use ($pembayaran) {
            if ($pembayaran->wasChanged('bukti_transfer') && filled($pembayaran->bukti_transfer) && ! $this->fromAdmin()) {
                $this->emit(AnalyticsEvent::PROOF_SUBMITTED, $pembayaran, $this->identityFor($pembayaran));
            }
            if ($pembayaran->wasChanged('transaction_status') && $pembayaran->transaction_status === 'settlement') {
                $this->emitConfirmed($pembayaran);
            }
        });
    }

    private function emitConfirmed(Pembayaran $pembayaran): void
    {
        // Atribusi visitor diwarisi dari event checkout (webhook tidak punya cookie).
        $this->emit(AnalyticsEvent::DONATION_CONFIRMED, $pembayaran, $this->identityFor($pembayaran));
    }

    private function identityFor(Pembayaran $pembayaran): array
    {
        $checkout = AnalyticsEvent::query()
            ->where('event_type', AnalyticsEvent::CHECKOUT_STARTED)
            ->where('pembayaran_id', $pembayaran->getKey())
            ->first(['visitor_id', 'session_id']);

        return [
            'visitor_id' => $checkout?->visitor_id,
            'session_id' => $checkout?->session_id,
        ];
    }

    private function emit(string $type, Pembayaran $pembayaran, array $identity): void
    {
        if (! $this->recorder->enabled()) {
            return;
        }

        $this->recorder->record($type, $identity + [
            'pembayaran_id' => $pembayaran->getKey(),
            'campaign_id' => $pembayaran->donasi()->value('campaign_id'),
        ]);
    }

    private function fromAdmin(): bool
    {
        $user = request()?->user();

        return $user && ($user->role ?? null) === 'admin';
    }

    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
