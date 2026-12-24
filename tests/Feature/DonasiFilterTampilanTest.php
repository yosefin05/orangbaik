<?php

namespace Tests\Feature;

use App\Models\Filter;
use App\Models\Kategori;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DonasiFilterTampilanTest extends TestCase
{
    use RefreshDatabase;

    public function test_hasil_filter_kosong_menampilkan_satu_pesan_saja(): void
    {
        Kategori::create(['nama_kategori' => 'Zakat', 'slug' => 'zakat']);
        $filter = Filter::create(['nama_filter' => 'Bencana Alam', 'slug' => 'bencana-alam']);

        $this->get(route('donasi', ['kategori' => ['zakat'], 'filter_ids' => [$filter->id]]))
            ->assertOk()
            ->assertSee('Belum ada campaign yang cocok')
            ->assertSee('Lepas filter Bencana Alam')
            ->assertDontSee('Belum ada campaign darurat')
            ->assertDontSee('Semua kategori');
    }
}
