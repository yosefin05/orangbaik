<?php

namespace App\Services;

use App\Models\Donasi;
use App\Models\FonnteMessage;
use App\Models\Pembayaran;
use App\Support\IndonesianPhoneNumber;
use Illuminate\Support\Facades\DB;

/**
 * Menyambungkan pesan Fonnte yang belum punya donasi (misalnya dikirim dari
 * dashboard Fonnte) lewat link donasi di isi pesannya. Tidak mengirim pesan,
 * tidak menghapus riwayat, dan tidak menyentuh pesan yang sudah tersambung.
 */
class FonnteHistoryLinker
{
    /**
     * @return array{diperiksa:int,cocok:int,tanpa_link_donasi:int,donasi_tidak_ada:int,nomor_beda:int,donasi:array<int,int>}
     */
    public function link(bool $apply = false): array
    {
        $result = ['diperiksa' => 0, 'cocok' => 0, 'tanpa_link_donasi' => 0, 'donasi_tidak_ada' => 0, 'nomor_beda' => 0, 'donasi' => []];

        $messages = FonnteMessage::query()
            ->where('direction', 'outbound')
            ->whereNull('payment_id')
            ->orderBy('requested_at')->orderBy('id')
            ->get();

        foreach ($messages as $message) {
            $result['diperiksa']++;
            [$type, $id] = $this->donationLink((string) $message->message);

            if ($id === null) {
                $result['tanpa_link_donasi']++;
                continue;
            }

            $payment = $type === 'receipt'
                ? Donasi::query()->find($id)?->pembayaran
                : Pembayaran::query()->find($id);
            $donasi = $payment?->donasi;

            if (!$donasi) {
                $result['donasi_tidak_ada']++;
                continue;
            }

            // Link saja tidak cukup: nomor tujuan juga harus nomor donaturnya.
            if (IndonesianPhoneNumber::toInternational($message->target) !== $donasi->normalized_whatsapp_number
                || $donasi->normalized_whatsapp_number === null) {
                $result['nomor_beda']++;
                continue;
            }

            $result['cocok']++;
            $result['donasi'][$donasi->id] = $donasi->id;

            if ($apply) {
                DB::transaction(function () use ($message, $payment, $type) {
                    $message->forceFill([
                        'payment_id' => $payment->id,
                        'message_type' => $type,
                    ])->save();
                    $this->updateSummary($payment->fresh(), (string) $message->message_id);
                });
            }
        }

        $result['donasi'] = array_values($result['donasi']);

        return $result;
    }

    /** @return array{0:?string,1:?int} */
    private function donationLink(string $text): array
    {
        $hosts = array_filter(['orangbaik.id', 'www.orangbaik.id', parse_url((string) config('app.url'), PHP_URL_HOST)]);
        preg_match_all('~https?://[^\s<>"*]+~i', $text, $urls);

        foreach ($urls[0] as $url) {
            if (!in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), $hosts, true)) {
                continue;
            }
            $path = (string) parse_url($url, PHP_URL_PATH);
            if (preg_match('~^/kwitansi/(\d+)/akses$~', $path, $match)) {
                return ['receipt', (int) $match[1]];
            }
            if (preg_match('~^/donasi/instruksi/(\d+)$~', $path, $match)) {
                return ['follow_up', (int) $match[1]];
            }
        }

        return [null, null];
    }

    /** Ringkasan di pembayaran mengikuti pesan terbaru; ID dicatat agar webhook berikutnya cocok. */
    private function updateSummary(Pembayaran $payment, string $messageId): void
    {
        $latest = $payment->whatsappOutboundHistory()->last();
        $ids = array_map('strval', (array) $payment->whatsapp_message_ids);

        $payment->forceFill(array_merge(
            ['whatsapp_message_ids' => array_values(array_unique(array_filter([...$ids, $messageId])))],
            $latest ? [
                'whatsapp_delivery_status' => $latest->delivery_status === 'unknown' ? 'not_sent' : $latest->delivery_status,
                'whatsapp_sent_at' => $latest->requested_at,
                'whatsapp_delivered_at' => $latest->delivered_at,
                'whatsapp_read_at' => $latest->read_at,
                'whatsapp_replied_at' => $latest->replied_at,
            ] : []
        ))->save();
    }
}
