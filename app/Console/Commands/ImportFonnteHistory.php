<?php

namespace App\Console\Commands;

use App\Services\FonnteHistoryImportService;
use Illuminate\Console\Command;
use Throwable;

class ImportFonnteHistory extends Command
{
    protected $signature = 'fonnte:import-history {file : Path to the Fonnte XLSX export} {--apply : Persist the history (default is dry-run)}';

    protected $description = 'Import historical Fonnte messages by exact message ID without sending WhatsApp messages.';

    public function handle(FonnteHistoryImportService $importer): int
    {
        try {
            $result = $importer->import($this->argument('file'), (bool) $this->option('apply'));
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Impor riwayat Fonnte gagal: ' . $exception->getMessage());
            return self::FAILURE;
        }

        $this->info(sprintf(
            'Impor Fonnte %s. Baris: %d, cocok: %d, tersimpan: %d, perubahan pembayaran: %d, sudah sesuai: %d, tidak cocok: %d, ambigu: %d, tidak valid: %d.',
            $this->option('apply') ? 'DITERAPKAN' : 'DRY-RUN (database tidak diubah)',
            $result['rows'],
            $result['matched'],
            $result['stored'],
            $result['updated'],
            $result['unchanged'],
            $result['unmatched'],
            $result['ambiguous'],
            $result['invalid']
        ));

        if (!$this->option('apply')) {
            $this->warn('Ini hanya simulasi. Periksa hasilnya sebelum menjalankan ulang dengan --apply.');
        }

        return self::SUCCESS;
    }
}
