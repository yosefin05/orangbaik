<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Campaign_Fundraiser;
use App\Models\Donasi;
use App\Models\Kategori;
use App\Models\Pembayaran;
use App\Models\PaymentChannel;
use App\Models\PaymentGateway;
use App\Models\Penggalang_Dana;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampaignFundraiserImpactTest extends TestCase
{
    use RefreshDatabase;

    public function test_campaign_shows_each_active_fundraisers_unique_donors_and_settled_total(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $fundraiserUser = User::factory()->create(['name' => 'Yosi']);

        $penggalang = Penggalang_Dana::create([
            'user_id' => $owner->id,
            'verified_by' => $admin->id,
            'jenis_penggalang' => 'organisasi',
            'foto_profil' => 'profil.jpg',
            'nama_penggalang' => 'Yayasan Campaign',
            'email' => 'yayasan@example.com',
            'no_telepon' => '081234567890',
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
            'judul' => 'Campaign Dampak Fundraiser',
            'slug' => 'campaign-dampak-fundraiser',
            'deskripsi' => 'Deskripsi campaign',
            'tanggal_mulai' => now()->subDay(),
            'tanggal_berakhir' => now()->addDays(30),
            'target_donasi' => 20000000,
            'minimal_donasi' => 10000,
            'is_active' => true,
            'campaign_type' => 'regular',
            'approval_status' => 'approved',
        ]);

        $fundraiser = Campaign_Fundraiser::create([
            'campaign_id' => $campaign->id,
            'user_id' => $fundraiserUser->id,
            'status' => 'active',
        ]);

        $gateway = PaymentGateway::create([
            'name' => 'Manual Transfer',
            'code' => 'manual',
            'driver' => 'manual',
            'is_active' => true,
        ]);
        $channel = PaymentChannel::create([
            'payment_gateway_id' => $gateway->id,
            'name' => 'Transfer Bank BCA',
            'channel_code' => 'bca',
            'payment_type' => 'transfer',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        foreach ([
            ['donor-one@example.com', 5000000, 'settlement'],
            ['donor-two@example.com', 3000000, 'settlement'],
            ['pending@example.com', 4000000, 'pending'],
        ] as [$email, $amount, $status]) {
            $donasi = Donasi::create([
                'campaign_id' => $campaign->id,
                'fundraiser_id' => $fundraiser->id,
                'nama_donatur' => 'Donatur',
                'email' => $email,
                'no_hp' => '081234567890',
                'nominal' => $amount,
                'is_anonim' => false,
            ]);

            Pembayaran::create([
                'donasi_id' => $donasi->id,
                'payment_channel_id' => $channel->id,
                'payment_gateway_id' => $gateway->id,
                'payment_token' => (string) \Illuminate\Support\Str::uuid(),
                'order_id' => 'ORD-' . $donasi->id,
                'payment_type' => 'transfer',
                'transaction_status' => $status,
            ]);
        }

        $this->get(route('campaign.show', $campaign->slug))
            ->assertOk()
            ->assertSee('Fundraiser Aktif')
            ->assertSee('Yosi')
            ->assertSee('2 aksi donasi berhasil')
            ->assertSee('Rp8.000.000')
            ->assertDontSee('Rp12.000.000');
    }
}
