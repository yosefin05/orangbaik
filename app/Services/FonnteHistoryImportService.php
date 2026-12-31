<?php

namespace App\Services;

use App\Models\FonnteMessage;
use App\Models\Pembayaran;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Throwable;

class FonnteHistoryImportService
{
    /**
     * Store every export row by its exact Fonnte ID. A payment is linked only
     * when that ID belongs to exactly one payment; no phone/content guessing.
     *
     * @return array{rows:int,matched:int,updated:int,stored:int,unchanged:int,unmatched:int,ambiguous:int,invalid:int}
     */
    public function import(string $path, bool $apply = false): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('File riwayat Fonnte tidak ditemukan atau tidak dapat dibaca.');
        }

        $sheet = IOFactory::load($path)->getActiveSheet();
        $records = $sheet->toArray(null, true, true, true);
        if (count($records) < 2) {
            throw new RuntimeException('File riwayat Fonnte tidak memiliki baris data.');
        }

        $headers = [];
        foreach (array_shift($records) as $column => $heading) {
            $headers[strtolower(trim((string) $heading))] = $column;
        }
        foreach (['id', 'status', 'state', 'requested'] as $required) {
            if (!isset($headers[$required])) {
                throw new RuntimeException('Kolom wajib tidak ditemukan: ' . $required);
            }
        }

        $result = ['rows' => 0, 'matched' => 0, 'updated' => 0, 'stored' => 0, 'unchanged' => 0, 'unmatched' => 0, 'ambiguous' => 0, 'invalid' => 0];

        foreach ($records as $row) {
            if (array_filter($row, static fn ($value) => $value !== null && $value !== '') === []) {
                continue;
            }
            $result['rows']++;
            $messageId = $this->normalizeId($row[$headers['id']] ?? null);
            $statusRaw = trim((string) ($row[$headers['status']] ?? ''));
            $stateRaw = trim((string) ($row[$headers['state']] ?? ''));
            $sentAt = $this->parseDate($row[$headers['requested']] ?? null);

            if ($messageId === null || $sentAt === null) {
                $result['invalid']++;
                continue;
            }

            $matches = Pembayaran::query()
                ->whereJsonContains('whatsapp_message_ids', $messageId)
                ->when(ctype_digit($messageId), fn ($query) => $query->orWhereJsonContains('whatsapp_message_ids', (int) $messageId))
                ->limit(2)
                ->get();

            $payment = $matches->count() === 1 ? $matches->first() : null;
            if ($matches->isEmpty()) {
                $result['unmatched']++;
            } elseif ($matches->count() !== 1) {
                $result['ambiguous']++;
            } else {
                $result['matched']++;
            }

            $normalized = $this->normalizeStatus($statusRaw, $stateRaw);
            $existing = FonnteMessage::query()->where('message_id', $messageId)->first();
            $normalized = $this->preserveAdvancedStatus($existing?->delivery_status, $normalized);
            $attributes = [
                'direction' => 'outbound',
                'target' => $this->cell($row, $headers, 'target', 40),
                'message' => $this->cell($row, $headers, 'message'),
                'status' => $existing?->status ?? ($statusRaw !== '' ? mb_substr($statusRaw, 0, 40) : null),
                'state' => $existing?->state ?? ($stateRaw !== '' ? mb_substr($stateRaw, 0, 120) : null),
                'delivery_status' => $normalized,
                'requested_at' => $sentAt,
                'message_type' => $this->cell($row, $headers, 'type', 40),
                'schedule' => $this->cell($row, $headers, 'schedule', 120),
                'url' => $this->cell($row, $headers, 'url'),
                'recurring' => $this->cell($row, $headers, 'recurring', 40),
                'payment_id' => $payment?->id ?? $existing?->payment_id,
                'source' => $existing?->source ?? 'import',
            ];

            $ledgerChanged = !$existing;
            if ($existing) {
                foreach ($attributes as $key => $value) {
                    $current = $existing->getAttribute($key);
                    if ($key === 'requested_at' && $current instanceof DateTimeInterface) {
                        $current = Carbon::instance($current)->toDateTimeString();
                        $value = $value->toDateTimeString();
                    }
                    if ($current != $value) {
                        $ledgerChanged = true;
                        break;
                    }
                }
            }

            $paymentUpdates = $payment ? $this->paymentUpdates($payment, $normalized, $stateRaw, $sentAt) : [];
            if ($ledgerChanged) {
                $result['stored']++;
            }
            if ($paymentUpdates !== []) {
                $result['updated']++;
            }
            if (!$ledgerChanged && $paymentUpdates === [] && $payment !== null) {
                $result['unchanged']++;
            }

            if ($apply && ($ledgerChanged || $paymentUpdates !== [])) {
                DB::transaction(function () use ($messageId, $attributes, $payment, $paymentUpdates) {
                    FonnteMessage::query()->updateOrCreate(['message_id' => $messageId], $attributes);
                    if ($payment && $paymentUpdates !== []) {
                        $payment->forceFill($paymentUpdates)->save();
                    }
                });
            }
        }

        return $result;
    }

    private function paymentUpdates(Pembayaran $payment, string $normalized, string $stateRaw, Carbon $sentAt): array
    {
        $updates = [];
        if ($payment->whatsapp_sent_at === null) {
            $updates['whatsapp_sent_at'] = $sentAt;
        }

        $rank = ['not_sent' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'replied' => 4];
        $current = (string) ($payment->whatsapp_delivery_status ?: 'not_sent');
        if ($normalized === 'failed' && in_array($current, ['not_sent', 'sent'], true)) {
            $updates['whatsapp_delivery_status'] = 'failed';
        } elseif ($normalized !== 'failed' && $current !== 'failed' && ($rank[$normalized] ?? 0) > ($rank[$current] ?? 0)) {
            $updates['whatsapp_delivery_status'] = $normalized;
        }
        if ($payment->whatsapp_delivery_state === null && $stateRaw !== '') {
            $updates['whatsapp_delivery_state'] = $stateRaw;
        }

        return $updates;
    }


    private function preserveAdvancedStatus(?string $existing, string $incoming): string
    {
        if ($existing === null || $existing === '' || $existing === 'unknown') return $incoming;
        if ($existing === 'failed' && $incoming !== 'read' && $incoming !== 'replied') return $existing;
        $rank = ['unknown' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'replied' => 4];
        return ($rank[$existing] ?? 0) > ($rank[$incoming] ?? 0) ? $existing : $incoming;
    }

    private function normalizeStatus(string $status, string $state): string
    {
        $state = strtolower(trim($state));
        if (in_array($state, ['read', 'seen'], true)) return 'read';
        if (in_array($state, ['delivered', 'received'], true)) return 'delivered';
        if (in_array($state, ['failed', 'fail', 'invalid', 'expired', '0'], true)) return 'failed';
        if (strtolower(trim($status)) === 'sent') return 'sent';
        return 'unknown';
    }

    private function cell(array $row, array $headers, string $name, ?int $max = null): ?string
    {
        if (!isset($headers[$name])) return null;
        $value = trim((string) ($row[$headers[$name]] ?? ''));
        if ($value === '') return null;
        return $max ? mb_substr($value, 0, $max) : $value;
    }

    private function normalizeId(mixed $value): ?string
    {
        if (!is_scalar($value) || trim((string) $value) === '') return null;
        $id = trim((string) $value);
        if (str_ends_with($id, '.0') && is_numeric($id)) $id = substr($id, 0, -2);
        return $id;
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if ($value instanceof DateTimeInterface) return Carbon::instance($value);
        if (is_numeric($value)) {
            try {
                return Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value));
            } catch (Throwable) {
                return null;
            }
        }
        if (is_string($value) && trim($value) !== '') {
            try {
                return Carbon::parse($value, config('app.timezone'));
            } catch (Throwable) {
                return null;
            }
        }
        return null;
    }
}
