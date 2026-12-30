<?php

namespace App\Http\Controllers;

use App\Models\Donasi;
use App\Models\Pembayaran;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FonnteWebhookController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        if (!$this->authorized($request)) return response()->json(['message' => 'Unauthorized'], 401);
        $data = $request->validate(['id' => ['required', 'string', 'max:120'], 'status' => ['nullable', 'string', 'max:40'], 'stateid' => ['nullable', 'string', 'max:120'], 'state' => ['nullable', 'string', 'max:120']]);
        $payment = Pembayaran::query()->whereJsonContains('whatsapp_message_ids', $data['id'])->first();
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
        $rank = ['not_sent' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'replied' => 4];
        if ($normalized && (($rank[$normalized] ?? 0) >= ($rank[$payment->whatsapp_delivery_status] ?? 0) || $normalized === 'failed')) {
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
        $data = $request->validate(['sender' => ['required', 'string', 'max:30'], 'message' => ['nullable', 'string', 'max:10000'], 'timestamp' => ['nullable']]);
        $phone = preg_replace('/\D+/', '', $data['sender']);
        if (str_starts_with($phone, '0')) $phone = '62' . substr($phone, 1);
        $matches = Donasi::query()->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(no_hp, '+', ''), '-', ''), ' ', ''), '(', '') LIKE ?", ['%' . $phone])
            ->whereHas('pembayaran', fn ($q) => $q->whereNotNull('whatsapp_message_ids'))->with('pembayaran')->limit(2)->get();
        if ($matches->count() === 1 && $matches->first()->pembayaran) {
            $payment = $matches->first()->pembayaran;
            $payment->forceFill(['whatsapp_delivery_status' => 'replied', 'whatsapp_replied_at' => $payment->whatsapp_replied_at ?? now()])->save();
        }
        return response()->json(['ok' => true, 'matched' => $matches->count() === 1]);
    }

    private function authorized(Request $request): bool
    {
        $secret = (string) config('services.fonnte.webhook_secret');
        $provided = (string) ($request->query('key') ?: $request->header('X-Fonnte-Webhook-Secret'));
        return $secret !== '' && $provided !== '' && hash_equals($secret, $provided);
    }
}
