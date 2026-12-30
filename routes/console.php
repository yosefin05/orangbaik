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


Artisan::command('flip:sync-settlement-report {--start=} {--end=}', function (FlipSettlementReportSyncService $sync): int {
    $start = $this->option('start') ?: now()->subDay()->toDateString();
    $end = $this->option('end') ?: $start;

    try {
        $result = $sync->sync($start, $end);
    } catch (\Throwable $exception) {
        report($exception);
        $this->error('Flip Settlement Report gagal disinkronkan: ' . $exception->getMessage());

        return self::FAILURE;
    }

    $this->info(sprintf(
        'Flip Settlement Report selesai. Request: %s, baris: %d, cocok: %d, diperbarui: %d, dilewati: %d.',
        $result['request_id'],
        $result['rows'],
        $result['matched'],
        $result['updated'],
        $result['skipped']
    ));

    return self::SUCCESS;
})->purpose('Unduh dan cocokkan biaya serta nominal bersih dari Flip Settlement Report resmi.');

Schedule::command('flip:sync-settlement-report')
    ->dailyAt('03:00')
    ->withoutOverlapping();
