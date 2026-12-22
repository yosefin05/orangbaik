<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Kategori;
use App\Models\Penggalang_Dana;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicUiFinalizationTest extends TestCase
{
    use RefreshDatabase;

    private function penggalang(string $jenis, string $telp): Penggalang_Dana
    {
        return Penggalang_Dana::create([
            'user_id' => User::factory()->create()->id,
            'jenis_penggalang' => $jenis,
            'foto_profil' => 'profil.jpg',
            'nama_penggalang' => 'Penggalang ' . $jenis,
            'email' => $jenis . '@example.com',
            'no_telepon' => $telp,
            'alamat' => 'Surabaya',
            'status' => 'approved',
        ]);
    }

    private function campaign(Penggalang_Dana $penggalang, Kategori $kategori, string $judul): Campaign
    {
        return Campaign::create([
            'penggalang_dana_id' => $penggalang->id,
            'kategori_id' => $kategori->id,
            'thumbnail' => 'thumb.jpg',
            'judul' => $judul,
            'slug' => str($judul)->slug(),
            'deskripsi' => 'Deskripsi',
            'tanggal_mulai' => now()->subDay(),
            'tanggal_berakhir' => now()->addDays(30),
            'target_donasi' => 1000000,
            'minimal_donasi' => 10000,
            'is_active' => true,
            'campaign_type' => 'regular',
            'approval_status' => 'approved',
        ]);
    }

    private function fixtures(): void
    {
        $individu = $this->penggalang('individu', '081200000001');
        $organisasi = $this->penggalang('organisasi', '081200000002');
        $zakat = Kategori::create(['nama_kategori' => 'Zakat', 'slug' => 'zakat']);
        $wakaf = Kategori::create(['nama_kategori' => 'Wakaf', 'slug' => 'wakaf']);
        $infaq = Kategori::create(['nama_kategori' => 'Infaq', 'slug' => 'infaq']);

        $this->campaign($individu, $zakat, 'Alpha Zakat');
        $this->campaign($organisasi, $wakaf, 'Beta Wakaf');
        $this->campaign($organisasi, $infaq, 'Gamma Infaq');
    }

    private function titles(array $query): array
    {
        return $this->get(route('donasi', $query))->assertOk()
            ->viewData('campaigns')->pluck('judul')->sort()->values()->all();
    }

    public function test_category_and_fundraiser_type_filters_accept_multiple_values(): void
    {
        $this->fixtures();

        $this->assertSame(['Alpha Zakat', 'Beta Wakaf'], $this->titles(['kategori' => ['zakat', 'wakaf']]));
        $this->assertSame(['Beta Wakaf'], $this->titles(['kategori' => ['zakat', 'wakaf'], 'jenis' => ['organisasi']]));
        $this->assertCount(3, $this->titles(['jenis' => ['individu', 'organisasi']]));
        $this->assertSame(['Beta Wakaf'], $this->titles(['kategori' => ['zakat', 'wakaf'], 'q' => 'Beta']));
    }

    public function test_legacy_single_value_links_and_invalid_input_still_work(): void
    {
        $this->fixtures();

        $this->assertSame(['Alpha Zakat'], $this->titles(['kategori' => 'zakat']));
        $this->assertSame(['Alpha Zakat'], $this->titles(['jenis_penggalang' => 'individu']));
        $this->assertSame([], $this->titles(['kategori' => 'tidak-ada']));
        $this->assertCount(3, $this->titles(['jenis' => ['abc'], 'filter_ids' => ['x']]));
        $this->get('/donasi?kategori[0][x]=1&jenis[0][y]=2')->assertOk();
    }

    public function test_pagination_keeps_the_selected_filters(): void
    {
        $penggalang = $this->penggalang('individu', '081200000001');
        $zakat = Kategori::create(['nama_kategori' => 'Zakat', 'slug' => 'zakat']);
        foreach (range(1, 13) as $i) {
            $this->campaign($penggalang, $zakat, 'Program ' . $i);
        }

        $response = $this->get(route('donasi', ['kategori' => ['zakat'], 'jenis' => ['individu']]))->assertOk();
        $next = $response->viewData('campaigns')->nextPageUrl();

        $this->assertStringContainsString('kategori', $next);
        $this->assertStringContainsString('jenis', $next);
        $response->assertSee('class="ob-pagination"', false);
        $this->get($next)->assertOk()->assertViewHas('campaigns', fn ($page) => $page->count() === 1);
    }

    public function test_public_profile_hides_management_actions_from_other_fundraisers(): void
    {
        $milikOrang = $this->penggalang('individu', '081200000001');
        $pengunjung = $this->penggalang('organisasi', '081200000002');

        $this->actingAs($pengunjung->user)
            ->get(route('profil.penggalang', $milikOrang->slug))
            ->assertOk()
            ->assertDontSee('Tambahkan Campaign');

        $this->actingAs($milikOrang->user)
            ->get(route('profil.penggalang', $milikOrang->slug))
            ->assertOk()
            ->assertSee('Tambahkan Campaign');
    }

    public function test_homepage_shows_fallback_hero_and_no_empty_statistics(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Berbagi kebaikan jadi lebih mudah')
            ->assertSee('Mulai Galang Dana')
            ->assertDontSee('Donasi terkumpul');
    }

    public function test_penggalang_type_filter_offers_exactly_four_types_and_each_filters_results(): void
    {
        $response = $this->get(route('donasi'))->assertOk();
        preg_match_all('/name="jenis\[\]"\s+value="([^"]+)"/', $response->getContent(), $matches);
        $this->assertSame(['individu', 'organisasi', 'yayasan_lembaga', 'komunitas'], array_values(array_unique($matches[1])));

        $this->get(route('donasi', ['jenis' => ['yayasan_lembaga', 'komunitas']]))
            ->assertOk()
            ->assertViewHas('selectedJenis', ['yayasan_lembaga', 'komunitas']);
    }

    public function test_yayasan_and_komunitas_filters_return_only_their_campaigns(): void
    {
        $this->fixtures();
        $zakat = Kategori::where('slug', 'zakat')->firstOrFail();
        $this->campaign($this->penggalang('yayasan_lembaga', '081200000003'), $zakat, 'Delta Yayasan');
        $this->campaign($this->penggalang('komunitas', '081200000004'), $zakat, 'Epsilon Komunitas');

        $this->assertSame(['Delta Yayasan'], $this->titles(['jenis' => ['yayasan_lembaga']]));
        $this->assertSame(['Delta Yayasan', 'Epsilon Komunitas'], $this->titles(['jenis' => ['yayasan_lembaga', 'komunitas']]));
    }
}
