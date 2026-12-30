<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Services\FlipSettlementSyncService;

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
