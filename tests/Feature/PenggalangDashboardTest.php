<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Campaign_Update;
use App\Models\Donasi;
use App\Models\Kategori;
use App\Models\Pembayaran;
use App\Models\PaymentChannel;
use App\Models\PaymentGateway;
use App\Models\Penggalang_Dana;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PenggalangDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Kategori $kategori;
    private PaymentChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kategori = Kategori::create(['nama_kategori' => 'Kemanusiaan', 'slug' => 'kemanusiaan']);

        $gateway = PaymentGateway::create([
            'name' => 'Manual Transfer', 'code' => 'manual', 'driver' => 'manual', 'is_active' => true,
        ]);
        $this->channel = PaymentChannel::create([
            'payment_gateway_id' => $gateway->id,
            'name' => 'Transfer Bank BCA',
            'channel_code' => 'bca',
            'payment_type' => 'transfer',
            'sort_order' => 1,
            'is_active' => true,
        ]);
    }

    private function penggalang(string $nama, string $status = 'approved'): array
    {
        $user = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);

        $penggalang = Penggalang_Dana::create([
            'user_id' => $user->id,
            'verified_by' => $admin->id,
            'jenis_penggalang' => 'organisasi',
            'foto_profil' => 'profil.jpg',
            'nama_penggalang' => $nama,
            'email' => str($nama)->slug() . '@example.com',
            'no_telepon' => '0812' . random_int(10000000, 99999999),
            'alamat' => 'Jakarta',
            'status' => $status,
        ]);

        return [$user, $penggalang];
    }

    private function campaign(Penggalang_Dana $penggalang, string $judul): Campaign
    {
        return Campaign::create([
            'penggalang_dana_id' => $penggalang->id,
            'kategori_id' => $this->kategori->id,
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

    private function donation(Campaign $campaign, int $nominal, string $status, string $nama = 'Donatur'): Donasi
    {
        $donasi = Donasi::create([
            'campaign_id' => $campaign->id,
            'nama_donatur' => $nama,
            'no_hp' => '08111111111',
            'nominal' => $nominal,
            'is_anonim' => false,
        ]);

        Pembayaran::create([
            'donasi_id' => $donasi->id,
            'payment_channel_id' => $this->channel->id,
            'payment_gateway_id' => $this->channel->payment_gateway_id,
            'payment_token' => (string) \Illuminate\Support\Str::uuid(),
            'order_id' => 'ORD-' . $donasi->id,
            'payment_type' => 'transfer',
            'transaction_status' => $status,
        ]);

        return $donasi;
    }

    public function test_dashboard_shows_only_the_owners_campaigns_and_donations(): void
    {
        [$userA, $penggalangA] = $this->penggalang('Yayasan Alpha');
        [, $penggalangB] = $this->penggalang('Yayasan Beta');

        $campaignA = $this->campaign($penggalangA, 'Campaign Milik Alpha');
        $campaignB = $this->campaign($penggalangB, 'Campaign Rahasia Beta');

        $this->donation($campaignA, 150000, 'settlement', 'Donatur Alpha');
        $this->donation($campaignB, 900000, 'settlement', 'Donatur Beta Rahasia');

        $this->actingAs($userA)
            ->get(route('penggalang.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Yayasan Alpha')
            ->assertSee('Campaign Milik Alpha')
            ->assertSee('Donatur Alpha')
            ->assertSee('Rp 150.000')
            ->assertDontSee('Campaign Rahasia Beta')
            ->assertDontSee('Donatur Beta Rahasia')
            ->assertDontSee('Rp 900.000')
            ->assertDontSee('Rp 1.050.000');
    }

    public function test_dashboard_counts_only_settled_donations(): void
    {
        [$user, $penggalang] = $this->penggalang('Yayasan Alpha');
        $campaign = $this->campaign($penggalang, 'Campaign Milik Alpha');

        $this->donation($campaign, 200000, 'settlement');
        $this->donation($campaign, 500000, 'pending');
        $this->donation($campaign, 700000, 'expire');

        $response = $this->actingAs($user)->get(route('penggalang.dashboard'))->assertOk();

        $response->assertSee('Rp 200.000');
        $response->assertDontSee('Rp 500.000');
        $response->assertDontSee('Rp 700.000');
        $response->assertSee('1 donasi menunggu pembayaran');
        $this->assertSame(200000, $response->viewData('totalDanaTerkumpul'));
    }

    public function test_dashboard_shows_empty_state_when_there_are_no_campaigns(): void
    {
        [$user] = $this->penggalang('Yayasan Alpha');

        $this->actingAs($user)
            ->get(route('penggalang.dashboard'))
            ->assertOk()
            ->assertSee('Buat Campaign Pertama')
            ->assertSee('Belum ada donasi lunas yang masuk.');
    }

    public function test_guest_and_non_approved_users_cannot_use_the_dashboard(): void
    {
        $this->get(route('penggalang.dashboard'))->assertRedirect(route('login'));

        [$pending] = $this->penggalang('Yayasan Menunggu', 'pending');
        $this->actingAs($pending)->get(route('penggalang.dashboard'))->assertRedirect(route('profile.user'));

        $plainUser = User::factory()->create(['role' => 'user']);
        $this->actingAs($plainUser)->get(route('penggalang.dashboard'))->assertRedirect(route('profile.user'));
    }

    public function test_other_fundraiser_cannot_open_campaign_management_links(): void
    {
        [$userA] = $this->penggalang('Yayasan Alpha');
        [, $penggalangB] = $this->penggalang('Yayasan Beta');
        $campaignB = $this->campaign($penggalangB, 'Campaign Rahasia Beta');

        $this->actingAs($userA)->get(route('campaign.edit', $campaignB->id))->assertForbidden();
    }

    public function test_receipt_uses_the_blue_logo_asset(): void
    {
        [$user, $penggalang] = $this->penggalang('Yayasan Alpha');
        $campaign = $this->campaign($penggalang, 'Campaign Milik Alpha');
        $donasi = $this->donation($campaign, 100000, 'settlement');
        $donasi->update(['user_id' => $user->id]);

        $this->assertFileExists(public_path('assets/logo-biru.png'));

        $this->actingAs($user)
            ->get(route('riwayat-donasi.kwitansi', $donasi))
            ->assertOk()
            ->assertSee('assets/logo-biru.png', false)
            ->assertDontSee('favicon.ico', false);
    }
    public function test_campaign_drafts_are_private_and_remain_editable_from_the_owner_dashboard(): void
    {
        [$user, $penggalang] = $this->penggalang('Yayasan Draft');
        $draft = $this->campaign($penggalang, 'Campaign Draft Pribadi');
        $draft->update([
            'publication_status' => 'draft',
            'is_active' => false,
        ]);

        $this->get(route('campaign.show', $draft->slug))->assertNotFound();

        $this->actingAs($user)
            ->get(route('penggalang.dashboard'))
            ->assertOk()
            ->assertSee('Campaign Draft Pribadi')
            ->assertSee('Lanjutkan Draft');
    }

    public function test_campaign_can_be_saved_as_a_partial_draft_without_publish_fields(): void
    {
        [$user, $penggalang] = $this->penggalang('Yayasan Partial Draft');

        $response = $this->actingAs($user)->post(route('campaign.store'), [
            'action' => 'draft',
            'judul' => 'Draft Campaign Belum Lengkap',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');
        $campaign = Campaign::where('judul', 'Draft Campaign Belum Lengkap')->firstOrFail();

        $response->assertRedirect(route('campaign.edit', $campaign));
        $this->assertSame('draft', $campaign->publication_status);
        $this->assertFalse($campaign->is_active);
        $this->assertNull($campaign->thumbnail);
        $this->assertNull($campaign->tanggal_mulai);
        $this->assertNull($campaign->target_donasi);
        $this->assertNull($campaign->kategori_id);
        $this->assertSame($penggalang->id, $campaign->penggalang_dana_id);
    }

    public function test_campaign_update_drafts_are_hidden_from_public_relation_and_listed_for_the_owner(): void
    {
        [$user, $penggalang] = $this->penggalang('Yayasan Kabar Draft');
        $campaign = $this->campaign($penggalang, 'Campaign dengan Draft Kabar');

        $draft = Campaign_Update::create([
            'judul_update' => 'Kabar Belum Diterbitkan',
            'isi_update' => null,
            'campaign_id' => $campaign->id,
            'user_id' => $user->id,
            'status' => 'draft',
        ]);

        $this->assertCount(0, $campaign->fresh()->campaignUpdates);

        $this->actingAs($user)
            ->get(route('penggalang.dashboard'))
            ->assertOk()
            ->assertSee('Draft Kabar Campaign')
            ->assertSee('Kabar Belum Diterbitkan')
            ->assertSee(route('campaign.update.edit', [$campaign->slug, $draft->id]));
    }

}
