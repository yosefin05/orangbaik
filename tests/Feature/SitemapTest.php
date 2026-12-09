<?php

namespace Tests\Feature;

use App\Models\Berita;
use App\Models\Campaign;
use App\Models\Kategori;
use App\Models\Penggalang_Dana;
use App\Models\User;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_returns_well_formed_xml_and_public_static_urls(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->assertStringContainsString(route('home'), $response->getContent());
        $this->assertStringContainsString(route('donasi'), $response->getContent());

        $xml = new DOMDocument();
        $this->assertTrue(
            @$xml->loadXML($response->getContent()),
            'Sitemap response must be valid XML.'
        );
    }

    public function test_sitemap_includes_public_campaigns_and_excludes_pending_campaigns(): void
    {
        $user = User::factory()->create();
        $kategori = Kategori::create([
            'nama_kategori' => 'Kemanusiaan',
            'slug' => 'kemanusiaan',
        ]);
        $penggalang = Penggalang_Dana::create([
            'user_id' => $user->id,
            'nama_penggalang' => 'Penggalang Sitemap Test',
            'jenis_penggalang' => 'individu',
            'alamat' => 'Sidoarjo',
            'deskripsi' => 'Deskripsi',
            'visi' => 'Visi',
            'misi' => 'Misi',
            'email' => 'sitemap@example.com',
            'no_telepon' => '08123456789',
            'status' => 'approved',
        ]);

        Campaign::create([
            'thumbnail' => 'campaign.jpg',
            'judul' => 'Campaign Publik Sitemap',
            'slug' => 'campaign-publik-sitemap',
            'custom_slug' => 'campaign-publik-sitemap',
            'deskripsi' => 'Campaign yang sudah disetujui.',
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_berakhir' => now()->addDays(30)->toDateString(),
            'target_donasi' => 1000000,
            'minimal_donasi' => 5000,
            'kategori_id' => $kategori->id,
            'penggalang_dana_id' => $penggalang->id,
            'is_active' => true,
            'campaign_type' => 'regular',
            'approval_status' => 'approved',
        ]);

        Campaign::create([
            'thumbnail' => 'pending.jpg',
            'judul' => 'Campaign Pending Sitemap',
            'slug' => 'campaign-pending-sitemap',
            'deskripsi' => 'Campaign yang belum disetujui.',
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_berakhir' => now()->addDays(30)->toDateString(),
            'target_donasi' => 1000000,
            'minimal_donasi' => 5000,
            'kategori_id' => $kategori->id,
            'penggalang_dana_id' => $penggalang->id,
            'is_active' => true,
            'campaign_type' => 'emergency',
            'approval_status' => 'pending',
        ]);

        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $response->assertSee(url('/campaign-publik-sitemap'));
        $response->assertDontSee('campaign-pending-sitemap');
    }

    public function test_sitemap_includes_news_using_the_public_custom_slug(): void
    {
        $user = User::factory()->create();

        Berita::create([
            'thumbnail' => 'berita-sitemap-test.jpg',
            'judul' => 'Berita Sitemap Test',
            'isi' => 'Isi berita untuk pengujian sitemap.',
            'slug' => 'berita-sitemap-test',
            'custom_slug' => 'kabar-sitemap-test',
            'user_id' => $user->id,
        ]);

        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $response->assertSee(route('berita.show', 'kabar-sitemap-test'));
    }
}
