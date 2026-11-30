<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Kategori;
use App\Models\Penggalang_Dana;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class CustomCampaignSlugTest extends TestCase
{
    use RefreshDatabase;

    public function test_custom_slug_contract_accepts_single_word_and_hyphenated_values(): void
    {
        $rules = ['custom_slug' => Campaign::customSlugRules()];

        $this->assertTrue(Validator::make(['custom_slug' => 'sudan'], $rules)->passes());
        $this->assertTrue(Validator::make(['custom_slug' => 'bantu-sudan-123'], $rules)->passes());
        $this->assertFalse(Validator::make(['custom_slug' => 'bantu_sudan'], $rules)->passes());
        $this->assertFalse(Validator::make(['custom_slug' => 'create'], $rules)->passes());
        $this->assertFalse(Validator::make(['custom_slug' => 'edit'], $rules)->passes());
    }

    public function test_custom_slug_is_unique_and_root_route_accepts_legacy_and_single_word_links(): void
    {
        $rules = ['custom_slug' => Campaign::customSlugRules()];

        $user = User::factory()->create();
        $kategori = Kategori::create([
            'nama_kategori' => 'Kemanusiaan',
            'slug' => 'kemanusiaan',
        ]);
        $penggalang = Penggalang_Dana::create([
            'user_id' => $user->id,
            'nama_penggalang' => 'Penggalang Test',
            'jenis_penggalang' => 'individu',
            'alamat' => 'Sidoarjo',
            'deskripsi' => 'Deskripsi',
            'visi' => 'Visi',
            'misi' => 'Misi',
            'email' => 'test@example.com',
            'no_telepon' => '08123456789',
            'status' => 'approved',
        ]);

        Campaign::create([
            'thumbnail' => 'campaign.jpg',
            'judul' => 'Campaign Existing',
            'slug' => 'campaign-existing-123',
            'custom_slug' => 'sudan',
            'deskripsi' => 'Deskripsi',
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

        $this->assertFalse(Validator::make(['custom_slug' => 'sudan'], $rules)->passes());

        $routes = app('router')->getRoutes();
        $this->assertSame('campaign.legacy', $routes->match(Request::create('/sudan', 'GET'))->getName());
        $this->assertSame('campaign.legacy', $routes->match(Request::create('/legacy-campaign-123', 'GET'))->getName());
    }
}
