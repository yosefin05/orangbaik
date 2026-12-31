<?php

namespace App\\Services;

use App\\Models\\Pembayaran;
use DateTimeInterface;
use Illuminate\\Support\\Carbon;
use Illuminate\\Support\\Facades\\DB;
use PhpOffice\\PhpSpreadsheet\\IOFactory;
use RuntimeException;
use Throwable;

class FonnteHistoryImportService
{
    /**
     * Import only rows whose Fonnte message ID already exists on exactly one
     * payment. Phone/message-content heuristics are intentionally not used.
     *
     * @return array{rows:int,matched:int,updated:int,unchanged:int,unmatched:int,ambiguous:int,invalid:int}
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

        $result = ['rows' => 0, 'matched' => 0, 'updated' => 0, 'unchanged' => 0, 'unmatched' => 0, 'ambiguous' => 0, 'invalid' => 0];

        foreach ($records as $row) {
            if (array_filter($row, static fn ($value) => $value !== null && $value !== '') === []) {
                continue;
            }
            $result['rows']++;
            $messageId = $this->normalizeId($row[$headers['id']] ?? null);
            $status = strtolower(trim((string) ($row[$headers['status']] ?? '')));
            $state = strtolower(trim((string) ($row[$headers['state']] ?? '')));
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

            if ($matches->isEmpty()) {
                $result['unmatched']++;
                continue;
            }
            if ($matches->count() !== 1) {
                $result['ambiguous']++;
                continue;
            }

            $result['matched']++;
            $payment = $matches->first();
            $updates = [];

            // Requested is the send-request time, never the read/delivery time.
            if ($payment->whatsapp_sent_at === null) {
                $updates['whatsapp_sent_at'] = $sentAt;
            }

            // Only explicit states are normalized. Fonnte state "2" is retained
            // verbatim and is NOT guessed to mean delivered/read.
            $normalized = match (true) {
                in_array($state, ['read', 'seen'], true) => 'read',
                in_array($state, ['delivered', 'received'], true) => 'delivered',
                in_array($state, ['failed', 'fail', 'invalid', 'expired', '0'], true) => 'failed',
                $status === 'sent' => 'sent',
                default => null,
            };

            $rank = ['not_sent' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'replied' => 4];
            $current = (string) ($payment->whatsapp_delivery_status ?: 'not_sent');
            if ($normalized === 'failed' && in_array($current, ['not_sent', 'sent'], true)) {\n                $updates['whatsapp_delivery_status'] = 'failed';\n            } elseif ($normalized !== null && $normalized !== 'failed' && $current !== 'failed' && ($rank[$normalized] ?? 0) > ($rank[$current] ?? 0)) {
                $updates['whatsapp_delivery_status'] = $normalized;
            }

            // Keep the callback's raw state if it already exists; importing old
            // history must not overwrite a newer webhook observation.
            if ($payment->whatsapp_delivery_state === null && $state !== '') {
                $updates['whatsapp_delivery_state'] = (string) ($row[$headers['state']] ?? '');
            }

            if ($updates === []) {
                $result['unchanged']++;
                continue;
            }

            if ($apply) {
                DB::transaction(fn () => $payment->forceFill($updates)->save());
                $result['updated']++;
            } else {
                $result['updated']++;
            }
        }

        return $result;
    }

    private function normalizeId(mixed $value): ?string
    {
        if (!is_scalar($value) || trim((string) $value) === '') {
            return null;
        }
        $id = trim((string) $value);
        if (str_ends_with($id, '.0') && is_numeric($id)) {
            $id = substr($id, 0, -2);
        }
        return $id;
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value);
        }
        if (is_numeric($value)) {
            try {
                return Carbon::instance(\\PhpOffice\\PhpSpreadsheet\\Shared\\Date::excelToDateTimeObject((float) $value));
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
