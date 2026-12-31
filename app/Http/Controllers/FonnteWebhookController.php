<?php

namespace App\Http\Controllers;

use App\Models\Pembayaran;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FonnteWebhookController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        if (!$this->authorized($request)) return response()->json(['message' => 'Unauthorized'], 401);
        $this->readJsonBody($request);
        // Fonnte mengirim id berupa angka, dan update lanjutan bisa hanya berisi stateid.
        $data = $request->validate([
            'id' => ['required_without:stateid', 'nullable', 'max:120'],
            'status' => ['nullable', 'string', 'max:40'],
            'stateid' => ['nullable', 'max:120'],
            'state' => ['nullable', 'max:120'],
        ]);
        $id = (string) ($data['id'] ?? '');
        $stateId = (string) ($data['stateid'] ?? '');
        // stateid disimpan bersama daftar ID pesan (berprefiks) agar bisa dicocokkan nanti.
        $stateKey = $stateId !== '' ? 'stateid:' . $stateId : null;
        $key = $id !== '' ? $id : $stateKey;
        $payment = $key ? Pembayaran::query()->whereJsonContains('whatsapp_message_ids', $key)->first() : null;
        if (!$payment) return response()->json(['ok' => true, 'matched' => false]);
        $status = strtolower((string) ($data['status'] ?? ''));
        $state = strtolower((string) ($data['state'] ?? ''));
        $value = $state ?: $status;
        $normalized = match (true) {
            str_contains($value, 'read'), str_contains($value, 'seen') => 'read',
            str_contains($value, 'deliver'), str_contains($value, 'received') => 'delivered',
            str_contains($value, 'fail'), str_contains($value, 'invalid'), str_contains($value, 'expired') => 'failed',
            str_contains($value, 'sent') => 'sent',
            default => null,
        };
        $updates = ['whatsapp_delivery_state' => $data['state'] ?? $data['status'] ?? null];
        if ($stateKey && !in_array($stateKey, $payment->whatsapp_message_ids ?? [], true)) {
            $updates['whatsapp_message_ids'] = [...($payment->whatsapp_message_ids ?? []), $stateKey];
        }
        $rank = ['not_sent' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'replied' => 4];
        if ($normalized && (($rank[$normalized] ?? 0) >= ($rank[$payment->whatsapp_delivery_status] ?? 0) || ($normalized === 'failed' && ($rank[$payment->whatsapp_delivery_status] ?? 0) < $rank['delivered']))) {
            $updates['whatsapp_delivery_status'] = $normalized;
            if (in_array($normalized, ['delivered', 'read'], true)) $updates['whatsapp_delivered_at'] = $payment->whatsapp_delivered_at ?? now();
            if ($normalized === 'read') $updates['whatsapp_read_at'] = $payment->whatsapp_read_at ?? now();
        }
        $payment->forceFill($updates)->save();
        return response()->json(['ok' => true]);
    }

    public function incoming(Request $request): JsonResponse
    {
        if (!$this->authorized($request)) return response()->json(['message' => 'Unauthorized'], 401);
        $this->readJsonBody($request);
        $data = $request->validate(['sender' => ['required', 'max:30'], 'message' => ['nullable', 'string', 'max:10000'], 'timestamp' => ['nullable']]);
        $phone = preg_replace('/\D+/', '', (string) $data['sender']);
        if (str_starts_with($phone, '0')) $phone = '62' . substr($phone, 1);
        // Tanpa batas ini, sender tanpa angka akan cocok dengan semua nomor.
        if (strlen($phone) < 9) return response()->json(['ok' => true, 'matched' => false]);
        // Cocokkan tanpa kode negara/nol depan agar data lama format 08... tetap terbaca.
        $phone = preg_replace('/^62/', '', $phone);

        // Donatur berulang: balasan dikaitkan ke pesan yang paling terakhir dikirim.
        $payment = Pembayaran::query()
            ->whereNotNull('whatsapp_message_ids')
            ->whereHas('donasi', fn ($q) => $q->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(no_hp, '+', ''), '-', ''), ' ', ''), '(', '') LIKE ?", ['%' . $phone]))
            ->orderByDesc('whatsapp_sent_at')->orderByDesc('id')
            ->first();
        $payment?->forceFill(['whatsapp_delivery_status' => 'replied', 'whatsapp_replied_at' => $payment->whatsapp_replied_at ?? now()])->save();

        return response()->json(['ok' => true, 'matched' => $payment !== null]);
    }

    /** Contoh resmi Fonnte membaca body JSON mentah; jangan bergantung pada header Content-Type. */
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
