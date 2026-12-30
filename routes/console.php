<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Services\FlipSettlementSyncService;
use App\Services\FlipSettlementReportSyncService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('analytics:prune')->dailyAt('02:30');

Schedule::command('fonnte:process-donor-messages')
    ->everyMinute()
    ->withoutOverlapping();

Artisan::command('flip:sync-settlements', function (FlipSettlementSyncService $sync): void {
    $result = $sync->sync();

    $this->info(sprintf(
        'Flip settlement sync selesai. Diperiksa: %d, diperbarui: %d, dilewati: %d, gagal: %d.',
        $result['checked'],
        $result['updated'],
        $result['skipped'],
        $result['failed']
    ));
})->purpose('Sinkronisasi status settlement Flip tanpa mengubah status pembayaran.');

Schedule::command('flip:sync-settlements')
    ->everyFiveMinutes()
    ->withoutOverlapping();


Artisan::command('flip:sync-settlement-report {--start=} {--end=} {--file=} {--apply}', function (FlipSettlementReportSyncService $sync): int {
    try {
        if ($file = $this->option('file')) {
            $apply = (bool) $this->option('apply');
            $result = $sync->importXlsx($file, $apply);
            $this->info(sprintf(
                'Impor XLSX Flip %s. Baris: %d, cocok: %d, diperbarui: %d, dilewati: %d.',
                $apply ? 'DITERAPKAN' : 'SIMULASI (belum ada data diubah)',
                $result['rows'],
                $result['matched'],
                $result['updated'],
                $result['skipped']
            ));
            if (!$apply) {
                $this->warn('Periksa hasil simulasi. Tambahkan --apply hanya jika hasilnya sudah benar.');
            }
            return 0;
        }

        $start = $this->option('start') ?: now()->subDay()->toDateString();
        $end = $this->option('end') ?: $start;
        $result = $sync->sync($start, $end);
    } catch (\Throwable $exception) {
        report($exception);
        $this->error('Flip Settlement Report gagal disinkronkan: ' . $exception->getMessage());
        return 1;
    }

    $this->info(sprintf(
        'Flip Settlement Report selesai. Request: %s, baris: %d, cocok: %d, diperbarui: %d, dilewati: %d.',
        $result['request_id'],
        $result['rows'],
        $result['matched'],
        $result['updated'],
        $result['skipped']
    ));
    return 0;
})->purpose('Unduh laporan Flip melalui API atau impor XLSX resmi secara aman.');

Schedule::command('flip:sync-settlement-report')
    ->dailyAt('03:00')
    ->withoutOverlapping();
