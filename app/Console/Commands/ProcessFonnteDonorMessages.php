<?php

namespace App\\Console\\Commands;

use App\\Services\\FonnteDonorAutomation;
use Illuminate\\Console\\Command;

class ProcessFonnteDonorMessages extends Command
{
    protected $signature = 'fonnte:process-donor-messages';

    protected $description = 'Kirim maksimal satu follow-up atau e-kwitansi donatur melalui Fonnte.';

    public function handle(FonnteDonorAutomation $automation): int
    {
        $result = $automation->processOne();

        if ($result['sent']) {
            $this->info('Pesan ' . $result['type'] . ' diterima oleh provider untuk order ' . $result['order_id'] . '.');
        } else {
            $this->line('Tidak ada pesan yang dikirim pada tick ini.');
        }

        return self::SUCCESS;
    }
}
