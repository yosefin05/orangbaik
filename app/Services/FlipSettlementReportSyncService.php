<?php

namespace App\Services;

use App\Models\Pembayaran;
use App\Models\PaymentGateway;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FlipSettlementReportSyncService
{
    private const PRODUCTION_BASE_URL = 'https://bigflip.id/api';
    private const SANDBOX_BASE_URL = 'https://api-sandbox.flip.id/api';
    private const REPORT_DOWNLOAD_HOST = 'storage.googleapis.com';

    /**
     * Generate, wait for, download and reconcile an official Flip settlement CSV.
     *
     * @return array{request_id:string,rows:int,matched:int,updated:int,skipped:int}
     */
    public function sync(string $startDate, string $endDate): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $startDate)->startOfDay();
        $end = Carbon::createFromFormat('Y-m-d', $endDate)->startOfDay();

        if ($end->lt($start)) {
            throw new \InvalidArgumentException('Tanggal akhir laporan tidak boleh sebelum tanggal awal.');
        }

        $gateway = PaymentGateway::query()->where('code', 'flip')->first();

        if (!$gateway) {
            throw new \RuntimeException('Konfigurasi payment gateway Flip tidak ditemukan.');
        }

        $mode = $gateway->activeCredentialMode();
        if (!in_array($mode, ['sandbox', 'staging', 'production'], true)) {
            throw new \RuntimeException('Mode kredensial Flip untuk Settlement Report tidak valid.');
        }

        $apiKey = $gateway->getCredentialForMode('api_key', $mode);
        if (blank($apiKey)) {
            throw new \RuntimeException('API Key Flip untuk mode aktif belum dikonfigurasi.');
        }

        $baseUrl = $this->baseUrl($gateway, $mode);
        $request = Http::connectTimeout(5)
            ->timeout(30)
            ->withBasicAuth($apiKey, '')
            ->acceptJson()
            ->asJson()
            ->post($baseUrl . '/v3/settlement-report/generate', [
                'settlement_date_start' => $start->toDateString(),
                'settlement_date_end' => $end->toDateString(),
            ]);

        if (!$request->successful()) {
            throw new \RuntimeException('Flip gagal membuat Settlement Report (HTTP ' . $request->status() . ').');
        }

        $requestId = $request->json('request_id');
        if (!is_string($requestId) || trim($requestId) === '') {
            throw new \RuntimeException('Flip tidak mengembalikan request_id Settlement Report yang valid.');
        }

        $fileUrl = $this->waitForReport($baseUrl, $apiKey, $requestId);
        $csv = $this->downloadReport($fileUrl);
        $rows = $this->parseCsv($csv);
        $result = $this->reconcileRows($rows);

        Log::info('Flip settlement report synchronized.', [
            'request_id' => $requestId,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'rows' => count($rows),
            'matched' => $result['matched'],
            'updated' => $result['updated'],
            'skipped' => $result['skipped'],
        ]);

        return ['request_id' => $requestId, 'rows' => count($rows)] + $result;
    }

    /**
     * Import a locally downloaded Flip XLSX report.
     * Without --apply this only previews the reconciliation; no rows are written.
     *
     * @return array{rows:int,matched:int,updated:int,skipped:int}
     */
    public function importXlsx(string $path, bool $apply = false): array
    {
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'xlsx' || !is_file($path) || !is_readable($path)) {
            throw new \InvalidArgumentException('File harus berupa XLSX yang tersedia dan bisa dibaca.');
        }

        $size = filesize($path);
        if ($size === false || $size <= 0 || $size > 25 * 1024 * 1024) {
            throw new \RuntimeException('Ukuran file XLSX kosong atau melebihi batas 25 MB.');
        }

        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            $sheetRows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        } catch (\Throwable $exception) {
            throw new \RuntimeException('File XLSX Flip tidak dapat dibaca: ' . $exception->getMessage(), 0, $exception);
        }

        if (count($sheetRows) < 2) {
            throw new \RuntimeException('Laporan XLSX tidak memiliki baris transaksi.');
        }

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new \RuntimeException('Tidak dapat menyiapkan pembaca XLSX.');
        }

        foreach ($sheetRows as $row) {
            fputcsv($stream, array_map(
                static fn ($value) => is_scalar($value) || $value === null ? (string) ($value ?? '') : '',
                $row
            ));
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        $rows = $this->parseCsv($csv === false ? '' : $csv);

        if ($rows === []) {
            throw new \RuntimeException('Tidak ada transaksi pada laporan XLSX yang dikenali.');
        }

        return ['rows' => count($rows)] + $this->reconcileRows($rows, $apply);
    }

    private function baseUrl(PaymentGateway $gateway, string $mode): string
    {
        if ($mode === 'production') {
            return self::PRODUCTION_BASE_URL;
        }

        if ($mode === 'sandbox') {
            // Settlement Report is an Accept Payment v3 endpoint. Flip's
            // current documentation assigns Accept Payment Sandbox to this
            // API origin; big_sandbox_api is for International Transfer.
            return self::SANDBOX_BASE_URL;
        }

        $origin = rtrim(trim((string) $gateway->getConfigValue('staging_base_url')), '/');
        $parts = parse_url($origin);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';

        if (
            blank($origin) ||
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
            throw new \RuntimeException('Staging Base URL Flip tidak valid.');
        }

        return $origin . '/big_api';
    }

    private function waitForReport(string $baseUrl, string $apiKey, string $requestId): string
    {
        // Flip generates reports asynchronously. Poll for at most five minutes.
        for ($attempt = 0; $attempt < 60; $attempt++) {
            if ($attempt > 0) {
                sleep(5);
            }

            $response = Http::connectTimeout(5)
                ->timeout(20)
                ->withBasicAuth($apiKey, '')
                ->acceptJson()
                ->get($baseUrl . '/v3/settlement/settlement-report/check-status', [
                    'request_id' => $requestId,
                ]);

            if (!$response->successful()) {
                throw new \RuntimeException('Gagal memeriksa status Settlement Report Flip (HTTP ' . $response->status() . ').');
            }

            $status = strtolower(trim((string) $response->json('status')));
            if ($status === 'completed') {
                $fileUrl = $response->json('file_url');

                if (!is_string($fileUrl) || trim($fileUrl) === '' || strtolower(trim($fileUrl)) === 'null') {
                    throw new \RuntimeException('Flip menyatakan laporan selesai tetapi tidak memberikan file_url.');
                }

                return $fileUrl;
            }

            if (in_array($status, ['failed', 'expired', 'error'], true)) {
                throw new \RuntimeException('Pembuatan Settlement Report Flip berakhir dengan status: ' . $status . '.');
            }

            if (!in_array($status, ['pending', 'processing', 'triggered', ''], true)) {
                throw new \RuntimeException('Status Settlement Report Flip tidak dikenal.');
            }
        }

        throw new \RuntimeException('Settlement Report Flip belum selesai setelah lima menit. Jalankan ulang perintah untuk meminta laporan baru.');
    }

    private function downloadReport(string $fileUrl): string
    {
        $parts = parse_url($fileUrl);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';

        if (
            !is_array($parts) ||
            strtolower((string) ($parts['scheme'] ?? '')) !== 'https' ||
            $host !== self::REPORT_DOWNLOAD_HOST ||
            isset($parts['user']) ||
            isset($parts['pass'])
        ) {
            throw new \RuntimeException('URL unduhan Settlement Report Flip tidak valid atau bukan storage.googleapis.com.');
        }

        $response = Http::connectTimeout(5)->timeout(60)->get($fileUrl);

        if (!$response->successful()) {
            throw new \RuntimeException('Gagal mengunduh file Settlement Report Flip (HTTP ' . $response->status() . ').');
        }

        $body = $response->body();
        if ($body === '' || strlen($body) > 25 * 1024 * 1024) {
            throw new \RuntimeException('Ukuran file Settlement Report Flip kosong atau melebihi batas 25 MB.');
        }

        return $body;
    }

    /**
     * Parse Flip's CSV report. Header aliases are normalized so harmless label
     * changes do not silently map a fee or net amount to the wrong column.
     *
     * @return array<int, array<string, mixed>>
     */
    private function parseCsv(string $contents): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        $firstLine = strtok($contents, "\r\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new \RuntimeException('Tidak dapat menyiapkan pembaca CSV Settlement Report.');
        }

        fwrite($stream, $contents);
        rewind($stream);

        $header = null;
        $headerMap = [];
        $dataRows = [];

        while (($cells = fgetcsv($stream, 0, $delimiter, '"', '\\')) !== false) {
            if ($header === null) {
                $normalized = array_map(fn ($value) => $this->normalizeHeader((string) $value), $cells);
                $candidate = $this->buildHeaderMap($normalized);

                if (isset($candidate['reference_id'], $candidate['gross_amount'], $candidate['fee'], $candidate['net_amount'])) {
                    $header = $cells;
                    $headerMap = $candidate;
                }

                continue;
            }

            if (count(array_filter($cells, fn ($value) => $value !== null && trim((string) $value) !== '')) === 0) {
                continue;
            }

            $row = [];
            foreach ($headerMap as $key => $index) {
                $row[$key] = $cells[$index] ?? null;
            }
            $dataRows[] = $row;
        }

        fclose($stream);

        if ($header === null) {
            throw new \RuntimeException('Header CSV Flip tidak dikenali. Data tidak diimpor agar kolom potongan dan nominal settled tidak tertukar.');
        }

        return $dataRows;
    }

    private function normalizeHeader(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
        $value = preg_replace('/[^a-z0-9]+/u', ' ', $value) ?? $value;

        return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
    }

    /**
     * @param array<int, string> $headers
     * @return array<string, int>
     */
    private function buildHeaderMap(array $headers): array
    {
        $aliases = [
            'reference_id' => ['reference id', 'merchant reference id', 'merchant reference', 'ref id'],
            'payment_id' => ['payment id', 'flip payment id', 'flip payment transaction id', 'transaction id', 'flip transaction id', 'id transaksi'],
            'gross_amount' => ['amount', 'amount rp', 'amount idr', 'gross amount', 'gross transaction amount', 'transaction amount', 'transaction amount rp', 'payment amount', 'nominal', 'nominal bayar rp'],
            'fee' => ['fee', 'fee rp', 'transaction fee', 'transaction fee rp', 'admin fee', 'fee amount', 'deduction', 'potongan', 'biaya admin rp'],
            'net_amount' => ['net amount', 'net amount rp', 'settled amount', 'settlement amount', 'nominal settled', 'nominal settled rp'],
            'settlement_date' => ['settlement date', 'settlement time', 'settled at', 'settlement datetime', 'waktu settlement', 'tanggal settlement'],
        ];

        $map = [];
        foreach ($aliases as $key => $accepted) {
            foreach ($headers as $index => $header) {
                if (in_array($header, $accepted, true)) {
                    $map[$key] = $index;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array{matched:int,updated:int,skipped:int}
     */
    private function reconcileRows(array $rows, bool $apply = true): array
    {
        $stats = ['matched' => 0, 'updated' => 0, 'skipped' => 0];

        foreach ($rows as $row) {
            $referenceId = trim((string) ($row['reference_id'] ?? ''));
            $paymentId = trim((string) ($row['payment_id'] ?? ''));
            $gross = $this->parseAmount($row['gross_amount'] ?? null);
            $fee = $this->parseAmount($row['fee'] ?? null);
            $net = $this->parseAmount($row['net_amount'] ?? null);

            if ($referenceId === '' || strtolower($referenceId) === 'null' || $gross === null || $fee === null || $net === null || $fee + $net !== $gross) {
                $stats['skipped']++;
                continue;
            }

            $payment = Pembayaran::query()
                ->with(['donasi:id,nominal', 'paymentGateway', 'paymentChannel.gateway'])
                ->where('order_id', $referenceId)
                ->where('transaction_status', 'settlement')
                ->first();

            if (!$payment || $payment->resolvedGateway()?->code !== 'flip') {
                $stats['skipped']++;
                continue;
            }

            $storedPaymentId = (string) data_get($payment->gateway_response, 'flip_payment_id', '');
            if ($paymentId !== '' && $storedPaymentId !== '' && !hash_equals($storedPaymentId, $paymentId)) {
                $stats['skipped']++;
                continue;
            }

            $expectedGross = (int) data_get($payment->gateway_response, 'final_amount', $payment->donasi?->nominal ?? 0);
            if ($expectedGross <= 0 || $gross !== $expectedGross) {
                $stats['skipped']++;
                continue;
            }

            $stats['matched']++;
            $updates = [
                'flip_transaction_fee' => $fee,
                'flip_net_amount' => $net,
                'flip_reference_id' => $referenceId,
                'flip_payment_transaction_id' => $paymentId !== '' ? $paymentId : ($storedPaymentId ?: null),
                'flip_settlement_status' => 'Settled',
                'flip_settlement_checked_at' => now(),
            ];

            $settlementDate = trim((string) ($row['settlement_date'] ?? ''));
            if ($settlementDate !== '' && strtolower($settlementDate) !== 'null') {
                try {
                    $updates['flip_settlement_at'] = Carbon::parse($settlementDate);
                } catch (\Throwable) {
                    // Preserve the independently verified settlement date if parsing fails.
                }
            }

            if ($apply) {
                $payment->forceFill($updates)->saveQuietly();
            }
            $stats['updated']++;
        }

        return $stats;
    }

    private function parseAmount(mixed $value): ?int
    {
        if (!is_scalar($value)) {
            return null;
        }

        $value = trim(str_ireplace(['idr', 'rp', ' '], '', (string) $value));
        if ($value === '') {
            return null;
        }

        // Accept whole-rupiah values with Indonesian or international grouping.
        // Decimal fractions are allowed only when they are all zero.
        if (preg_match('/^(\d{1,3}(?:,\d{3})+|\d+)\.(\d{1,2})$/D', $value, $match)) {
            if (trim($match[2], '0') !== '') {
                return null;
            }
            $value = str_replace(',', '', $match[1]);
        } elseif (preg_match('/^(\d{1,3}(?:\.\d{3})+|\d+),(\d{1,2})$/D', $value, $match)) {
            if (trim($match[2], '0') !== '') {
                return null;
            }
            $value = str_replace('.', '', $match[1]);
        } else {
            $value = preg_replace('/[.,](?=\d{3}(?:\D|$))/', '', $value) ?? $value;
            if (str_contains($value, '.') || str_contains($value, ',')) {
                return null;
            }
        }

        if (!preg_match('/^\d+$/D', $value)) {
            return null;
        }

        $amount = filter_var($value, FILTER_VALIDATE_INT);

        return $amount === false || $amount < 0 ? null : $amount;
    }
}
