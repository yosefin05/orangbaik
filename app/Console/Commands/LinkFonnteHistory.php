<?php

namespace App\Console\Commands;

use App\Services\FonnteHistoryLinker;
use Illuminate\Console\Command;

class LinkFonnteHistory extends Command
{
    protected $signature = 'fonnte:link-history {--apply : Simpan sambungan (tanpa opsi ini hanya simulasi)}';

    protected $description = 'Sambungkan riwayat pesan Fonnte ke donasi lewat link di isi pesan.';

    public function handle(FonnteHistoryLinker $linker): int
    {
        $result = $linker->link((bool) $this->option('apply'));

        $this->line(sprintf(
            '%s diperiksa=%d cocok=%d tanpa_link_donasi=%d donasi_tidak_ada=%d nomor_beda=%d',
            $this->option('apply') ? 'DISIMPAN' : 'SIMULASI',
            $result['diperiksa'],
            $result['cocok'],
            $result['tanpa_link_donasi'],
            $result['donasi_tidak_ada'],
            $result['nomor_beda']
        ));
        $this->line('ID donasi: ' . (implode(', ', $result['donasi']) ?: '-'));

        return self::SUCCESS;
    }
}
