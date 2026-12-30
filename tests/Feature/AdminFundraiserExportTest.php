<?php

namespace Tests\Feature;

use App\Models\Campaign_Fundraiser;
use Tests\TestCase;
use App\Models\User;
use App\Models\Campaign;
use App\Models\Kategori;
use App\Models\Penggalang_Dana;
use App\Models\PaymentGateway;
use App\Models\PaymentChannel;
use App\Models\Donasi;
use App\Models\Pembayaran;
use Illuminate\Foundation\Testing\RefreshDatabase;

class AdminFundraiserExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\KategoriSeeder::class);
        $this->seed(\Database\Seeders\PaymentGatewaySeeder::class);
        $this->seed(\Database\Seeders\PaymentChannelSeeder::class);
    }

    protected function createAdminUser(): User
    {
        return User::factory()->create([
            'role' => 'admin',
        ]);
    }

    protected function createCampaignWithDonations(): Campaign
    {
        $user = User::factory()->create();
        $rand = uniqid();

        $penggalang = Penggalang_Dana::create([
            'user_id'          => $user->id,
            'verified_by'      => $user->id,
            'jenis_penggalang' => 'organisasi',
            'foto_profil'      => 'profile.jpg',
            'nama_penggalang'  => 'Yayasan ' . $rand,
            'email'            => 'yayasan_' . $rand . '@example.com',
            'no_telepon'       => '08' . rand(100000000, 999999999),
            'alamat'           => 'Jakarta',
            'status'           => 'approved',
        ]);

        $kategori = Kategori::first();

        $campaign = Campaign::create([
            'penggalang_dana_id' => $penggalang->id,
            'kategori_id'        => $kategori->id,
            'thumbnail'          => 'thumb.jpg',
            'judul'              => 'Campaign Donasi ' . $rand,
            'slug'               => 'campaign-donasi-' . $rand,
            'deskripsi'          => 'Deskripsi campaign',
            'tanggal_mulai'      => now(),
            'tanggal_berakhir'   => now()->addDays(30),
            'target_donasi'      => 10000000,
            'status'             => 'approved',
            'is_active'          => true,
            'minimal_donasi'     => 5000,
        ]);

        $channel = PaymentChannel::first();

        // 1. Settlement donation
        $d1 = Donasi::create([
            'campaign_id'  => $campaign->id,
            'user_id'      => $user->id,
            'nama_donatur' => 'Ahmad Donatur',
            'email'        => 'ahmad@example.com',
            'no_hp'        => '0811111111',
            'nominal'      => 50000,
            'pesan_doa'    => 'Semoga berkah selalu',
            'is_anonim'    => false,
        ]);
        Pembayaran::create([
            'donasi_id'          => $d1->id,
            'payment_channel_id' => $channel->id,
            'order_id'           => 'OB-TEST-1',
            'transaction_status' => 'settlement',
            'paid_at'            => now(),
        ]);

        // 2. Pending donation
        $d2 = Donasi::create([
            'campaign_id'  => $campaign->id,
            'user_id'      => $user->id,
            'nama_donatur' => 'Budi Santoso',
            'email'        => 'budi@example.com',
            'no_hp'        => '0822222222',
            'nominal'      => 100000,
            'pesan_doa'    => 'Semoga lekas sembuh',
            'is_anonim'    => false,
        ]);
        Pembayaran::create([
            'donasi_id'          => $d2->id,
            'payment_channel_id' => $channel->id,
            'order_id'           => 'OB-TEST-2',
            'transaction_status' => 'pending',
        ]);

        return $campaign;
    }

    public function test_export_fundraiser_berisi_total_settlement_dan_mengikuti_filter(): void
    {
        $campaign = $this->createCampaignWithDonations();
        $fundraiser = Campaign_Fundraiser::create([
            'campaign_id' => $campaign->id,
            'user_id' => User::factory()->create(['name' => 'Rani Fundraiser'])->id,
        ]);
        Donasi::where('campaign_id', $campaign->id)->update(['fundraiser_id' => $fundraiser->id]);
        $admin = $this->createAdminUser();
        $total = (int) Donasi::where('fundraiser_id', $fundraiser->id)
            ->whereHas('pembayaran', fn ($q) => $q->where('transaction_status', 'settlement'))
            ->sum('nominal');

        $response = $this->actingAs($admin)->get(route('admin.fundraiser.export'))->assertOk();
        $content = $response->getContent();
        $this->assertSame("PK\x03\x04", substr($content, 0, 4));
        $this->assertStringContainsString('Rani Fundraiser', $content);
        $this->assertStringContainsString('<v>' . $total . '</v>', $content);

        $filtered = $this->actingAs($admin)->get(route('admin.fundraiser.export', ['status' => ['inactive']]))->assertOk();
        $this->assertStringNotContainsString('Rani Fundraiser', $filtered->getContent());

        $this->actingAs($admin)->get(route('admin.fundraiser.index'))
            ->assertOk()
            ->assertSee('Export Excel')
            ->assertSee('Rani Fundraiser');
    }

    public function test_export_fundraiser_ditolak_untuk_bukan_admin(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('admin.fundraiser.export'));

        $this->assertNotSame(200, $response->getStatusCode());
    }
}
