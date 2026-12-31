<?php

namespace App\Http\Controllers;

use App\Models\FonnteMessage;
use App\Models\Pembayaran;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FonnteWebhookController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        if (!$this->authorized($request)) return response()->json(['message' => 'Unauthorized'], 401);
        $this->readJsonBody($request);
        $data = $request->validate([
            'id' => ['required_without:stateid', 'nullable', 'max:120'],
            'status' => ['nullable', 'string', 'max:40'],
            'stateid' => ['nullable', 'max:120'],
            'state' => ['nullable', 'max:120'],
        ]);

        $id = trim((string) ($data['id'] ?? ''));
        $stateId = trim((string) ($data['stateid'] ?? ''));
        $stateKey = $stateId !== '' ? 'stateid:' . $stateId : null;
        $key = $id !== '' ? $id : $stateKey;
        $status = strtolower(trim((string) ($data['status'] ?? '')));
        $state = strtolower(trim((string) ($data['state'] ?? '')));
        $normalized = $this->normalizeStatus($state, $status);

        $message = null;
        if ($id !== '') {
            $message = FonnteMessage::query()->firstOrNew(['message_id' => $id]);
        } elseif ($stateId !== '') {
            $message = FonnteMessage::query()->where('provider_state_id', $stateId)->first();
        }
        if ($message) {
            $message->fill([
                'provider_state_id' => $stateId !== '' ? $stateId : $message->provider_state_id,
                'direction' => 'outbound',
                'status' => $data['status'] ?? $message->status,
                'state' => $data['state'] ?? $message->state,
                'delivery_status' => $normalized ? $this->preserveStatus($message->delivery_status, $normalized) : ($message->delivery_status ?? 'unknown'),
                'source' => $message->exists && $message->source === 'import' ? 'import' : 'webhook',
            ]);
            if (in_array($normalized, ['delivered', 'read'], true)) {
                $message->delivered_at ??= now();
            }
            if ($normalized === 'read') $message->read_at ??= now();
            $message->save();
        }

        $payment = $key ? Pembayaran::query()->whereJsonContains('whatsapp_message_ids', $key)->first() : null;
        if (!$payment) {
            return response()->json(['ok' => true, 'matched' => $message !== null]);
        }

        if ($message && !$message->payment_id) {
            $message->forceFill(['payment_id' => $payment->id])->save();
        }

        // Kolom status di pembayaran hanya mewakili pesan terbaru. Webhook untuk
        // pesan lama cukup memperbarui baris pesannya sendiri.
        $latest = $payment->whatsappOutboundHistory()->last();
        $isLatest = !$latest || ($message && $latest->is($message));

        $updates = $isLatest ? ['whatsapp_delivery_state' => $data['state'] ?? $data['status'] ?? null] : [];
        if ($stateKey && !in_array($stateKey, $payment->whatsapp_message_ids ?? [], true)) {
            $updates['whatsapp_message_ids'] = [...($payment->whatsapp_message_ids ?? []), $stateKey];
        }
        $rank = ['not_sent' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'replied' => 4];
        if ($isLatest && $normalized && (($rank[$normalized] ?? 0) >= ($rank[$payment->whatsapp_delivery_status] ?? 0) || ($normalized === 'failed' && ($rank[$payment->whatsapp_delivery_status] ?? 0) < $rank['delivered']))) {
            $updates['whatsapp_delivery_status'] = $normalized;
            if (in_array($normalized, ['delivered', 'read'], true)) $updates['whatsapp_delivered_at'] = $payment->whatsapp_delivered_at ?? now();
            if ($normalized === 'read') $updates['whatsapp_read_at'] = $payment->whatsapp_read_at ?? now();
        }
        $payment->forceFill($updates)->save();

        return response()->json(['ok' => true, 'matched' => true]);
    }

    public function incoming(Request $request): JsonResponse
    {
        if (!$this->authorized($request)) return response()->json(['message' => 'Unauthorized'], 401);
        $this->readJsonBody($request);
        $data = $request->validate([
            'sender' => ['required', 'max:30'],
            'message' => ['nullable', 'string', 'max:10000'],
            'timestamp' => ['nullable'],
        ]);
        $phone = preg_replace('/\D+/', '', (string) $data['sender']);
        if (str_starts_with($phone, '0')) $phone = '62' . substr($phone, 1);
        if (strlen($phone) < 9) return response()->json(['ok' => true, 'matched' => false]);
        $phone = preg_replace('/^62/', '', $phone);

        $repliedAt = $this->parseWebhookTimestamp($data['timestamp'] ?? null) ?? now();

        // Balasan milik pesan website terakhir yang dikirim ke nomor ini. Pesan dan
        // pembayarannya diambil dari baris yang sama agar tidak tercampur antar donasi.
        $outgoing = FonnteMessage::query()
            ->where('direction', 'outbound')
            ->whereNotNull('payment_id')
            ->where('delivery_status', '!=', 'failed')
            ->where(fn ($query) => $query->whereNull('message_id')->orWhere('message_id', 'not like', 'stateid:%'))
            ->where('target', 'like', '%' . $phone)
            // Jam pesan hasil impor mengikuti zona waktu file Fonnte, jadi batas
            // waktu hanya berlaku untuk pesan yang dicatat website sendiri.
            ->where(fn ($query) => $query->where('source', '!=', 'send')
                ->orWhere('requested_at', '<=', $repliedAt->copy()->addMinute()))
            ->orderByDesc('requested_at')
            ->orderByDesc('id')
            ->first();

        // Data lama yang dikirim sebelum ada riwayat per pesan.
        $payment = $outgoing
            ? Pembayaran::query()->find($outgoing->payment_id)
            : $this->findSentPaymentByPhone($phone);

        FonnteMessage::query()->create([
            'payment_id' => $payment?->id,
            'direction' => 'inbound',
            'target' => (string) $data['sender'],
            'message' => $data['message'] ?? null,
            'status' => 'received',
            'state' => 'incoming',
            'delivery_status' => 'replied',
            'requested_at' => $repliedAt,
            'replied_at' => $repliedAt,
            'source' => 'webhook',
        ]);

        $outgoing?->forceFill(['delivery_status' => 'replied', 'replied_at' => $outgoing->replied_at ?? $repliedAt])->save();

        $payment?->forceFill([
            'whatsapp_delivery_status' => 'replied',
            'whatsapp_replied_at' => $payment->whatsapp_replied_at ?? $repliedAt,
        ])->save();

        return response()->json(['ok' => true, 'matched' => $payment !== null || $outgoing !== null]);
    }


    private function findSentPaymentByPhone(string $phone): ?Pembayaran
    {
        $phoneSql = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(%s, '+', ''), '-', ''), ' ', ''), '(', ''), ')', ''), '.', '')";

        return Pembayaran::query()
            ->whereNotNull('whatsapp_message_ids')
            ->whereNotNull('whatsapp_sent_at')
            ->whereHas('donasi', function ($query) use ($phone, $phoneSql) {
                $query->whereRaw(sprintf($phoneSql, 'no_hp') . ' LIKE ?', ['%' . $phone])
                    ->orWhereHas('user', fn ($user) => $user->whereRaw(sprintf($phoneSql, 'nomor') . ' LIKE ?', ['%' . $phone]));
            })
            ->orderByDesc('whatsapp_sent_at')->orderByDesc('id')
            ->first();
    }

    private function preserveStatus(?string $existing, string $incoming): string
    {
        if ($existing === null || $existing === '' || $existing === 'unknown') return $incoming;
        if ($existing === 'failed' && $incoming !== 'read' && $incoming !== 'replied') return $existing;
        $rank = ['unknown' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'replied' => 4];
        return ($rank[$existing] ?? 0) > ($rank[$incoming] ?? 0) ? $existing : $incoming;
    }

    private function normalizeStatus(string $state, string $status): ?string
    {
        foreach ([$state, $status] as $value) {
            $candidate = match (true) {
                $value === '0' => 'failed',
                str_contains($value, 'read'), str_contains($value, 'seen') => 'read',
                str_contains($value, 'deliver'), str_contains($value, 'received') => 'delivered',
                str_contains($value, 'fail'), str_contains($value, 'invalid'), str_contains($value, 'expired') => 'failed',
                str_contains($value, 'sent') => 'sent',
                default => null,
            };
            if ($candidate !== null) return $candidate;
        }
        return null;
    }

    private function parseWebhookTimestamp(mixed $value): ?\Illuminate\Support\Carbon
    {
        if ($value === null || $value === '') return null;
        try {
            if (is_numeric($value)) {
                $timestamp = (int) $value;
                if ($timestamp > 9999999999) $timestamp = (int) floor($timestamp / 1000);
                return \Illuminate\Support\Carbon::createFromTimestamp($timestamp, config('app.timezone'));
            }
            return \Illuminate\Support\Carbon::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function readJsonBody(Request $request): void
    {
        if (!$request->isJson() && is_array($body = json_decode($request->getContent(), true))) {
            $request->merge($body);
        }
    }

    private function authorized(Request $request): bool
    {
        $secret = (string) config('services.fonnte.webhook_secret');
        $provided = (string) ($request->query('key') ?: $request->header('X-Fonnte-Webhook-Secret'));
        return $secret !== '' && $provided !== '' && hash_equals($secret, $provided);
    }
}
