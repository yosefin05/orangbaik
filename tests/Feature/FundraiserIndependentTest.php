<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Kategori;
use App\Models\Penggalang_Dana;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FundraiserIndependentTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_become_fundraiser_without_penggalang_dana_profile(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $penggalang = Penggalang_Dana::create([
            'user_id' => $owner->id,
            'verified_by' => $admin->id,
            'jenis_penggalang' => 'organisasi',
            'foto_profil' => 'profil.jpg',
            'nama_penggalang' => 'Yayasan Pemilik Campaign',
            'email' => 'pemilik@example.com',
            'no_telepon' => '08123456789',
            'alamat' => 'Sidoarjo',
            'status' => 'approved',
        ]);

        $kategori = Kategori::create([
            'nama_kategori' => 'Kemanusiaan',
            'slug' => 'kemanusiaan',
        ]);

        $campaign = Campaign::create([
            'penggalang_dana_id' => $penggalang->id,
            'kategori_id' => $kategori->id,
            'thumbnail' => 'thumb.jpg',
            'judul' => 'Campaign Uji Fundraiser Mandiri',
            'slug' => 'campaign-uji-fundraiser-mandiri',
            'deskripsi' => 'Deskripsi campaign',
            'tanggal_mulai' => now(),
            'tanggal_berakhir' => now()->addDays(30),
            'target_donasi' => 1000000,
            'minimal_donasi' => 10000,
            'is_active' => true,
            'campaign_type' => 'regular',
            'approval_status' => 'approved',
        ]);

        $fundraiser = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $this->actingAs($fundraiser)
            ->post(route('fundraiser.store', $campaign->slug))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('campaign_fundraiser', [
            'campaign_id' => $campaign->id,
            'user_id' => $fundraiser->id,
            'status' => 'active',
        ]);

        $this->assertDatabaseMissing('penggalang_dana', [
            'user_id' => $fundraiser->id,
        ]);
    }
}
