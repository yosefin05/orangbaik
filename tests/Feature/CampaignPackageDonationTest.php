<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Campaign_Package;
use App\Models\Kategori;
use App\Models\PaymentChannel;
use App\Models\PaymentGateway;
use App\Models\Penggalang_Dana;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampaignPackageDonationTest extends TestCase
{
    use RefreshDatabase;

    protected Campaign $campaign;
    protected Campaign $otherCampaign;
    protected PaymentChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);

        $penggalang = Penggalang_Dana::create([
            'user_id' => $user->id,
            'verified_by' => $admin->id,
            'jenis_penggalang' => 'organisasi',
            'foto_profil' => 'profil.jpg',
            'nama_penggalang' => 'Yayasan Kita',
            'email' => 'yayasan@example.com',
            'no_telepon' => '08123456789',
            'alamat' => 'Jakarta',
            'status' => 'approved',
        ]);

        $kategori = Kategori::create(['nama_kategori' => 'Kemanusiaan', 'slug' => 'kemanusiaan']);

        $make = fn (string $slug) => Campaign::create([
            'penggalang_dana_id' => $penggalang->id,
            'kategori_id' => $kategori->id,
            'thumbnail' => 'thumb.jpg',
            'judul' => 'Campaign ' . $slug,
            'slug' => $slug,
            'deskripsi' => 'Deskripsi',
            'tanggal_mulai' => now(),
            'tanggal_berakhir' => now()->addDays(30),
            'target_donasi' => 10000000,
            'minimal_donasi' => 10000,
            'is_active' => true,
            'campaign_type' => 'regular',
            'approval_status' => 'approved',
        ]);

        $this->campaign = $make('campaign-a');
        $this->otherCampaign = $make('campaign-b');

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

    private function package(Campaign $campaign, int $nominal, array $extra = []): Campaign_Package
    {
        return Campaign_Package::create(array_merge([
            'campaign_id' => $campaign->id,
            'judul' => 'Paket ' . $nominal,
            'deskripsi' => 'Deskripsi paket',
            'nominal' => $nominal,
        ], $extra));
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'payment_channel_id' => $this->channel->id,
            'sapaan' => 'Kak',
            'nama_donatur' => 'Donatur Baik',
            'no_hp' => '081299998888',
        ], $override);
    }

    public function test_donation_page_lists_active_packages_only(): void
    {
        $this->package($this->campaign, 50000, ['judul' => 'Paket Sembako']);
        $this->package($this->campaign, 75000, ['judul' => 'Paket Nonaktif', 'is_active' => false]);

        $this->get(route('donasi.create', $this->campaign->slug))
            ->assertOk()
            ->assertSee('Paket Sembako')
            ->assertSee('name="campaign_package_id"', false)
            ->assertDontSee('Paket Nonaktif');
    }

    public function test_donation_page_falls_back_to_preset_amounts_without_packages(): void
    {
        $this->get(route('donasi.create', $this->campaign->slug))
            ->assertOk()
            ->assertDontSee('name="campaign_package_id"', false)
            ->assertSee('Rp10.000');
    }

    public function test_checkout_renders_enabled_quantity_and_custom_nominal_features_with_packages(): void
    {
        $this->campaign->update([
            'enable_quantity' => true,
            'enable_custom_nominal' => true,
        ]);
        $this->package($this->campaign, 50000, ['judul' => 'Paket Berbagi']);

        $this->get(route('donasi.create', $this->campaign->slug))
            ->assertOk()
            ->assertSee('id="package_quantity"', false)
            ->assertSee('id="nominal_lainnya"', false)
            ->assertSee('Paket Berbagi');
    }

    public function test_checkout_hides_custom_nominal_when_campaign_feature_is_disabled(): void
    {
        $this->campaign->update(['enable_custom_nominal' => false]);
        $this->package($this->campaign, 50000);

        $this->get(route('donasi.create', $this->campaign->slug))
            ->assertOk()
            ->assertDontSee('id="nominal_lainnya"', false);
    }

    public function test_package_quantity_multiplies_database_price_and_is_persisted(): void
    {
        $this->campaign->update([
            'enable_quantity' => true,
            'default_quantity' => 1,
        ]);
        $package = $this->package($this->campaign, 50000);

        $this->postJson(route('donasi.store', $this->campaign->slug), $this->payload([
            'campaign_package_id' => $package->id,
            'package_quantity' => 3,
            'nominal' => 50000,
        ]))->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('donasi', [
            'campaign_id' => $this->campaign->id,
            'campaign_package_id' => $package->id,
            'package_quantity' => 3,
            'nominal' => 150000,
        ]);
    }

    public function test_custom_nominal_can_be_used_alongside_packages_when_enabled(): void
    {
        $this->campaign->update(['enable_custom_nominal' => true]);
        $this->package($this->campaign, 50000);

        $this->postJson(route('donasi.store', $this->campaign->slug), $this->payload([
            'nominal' => 10000,
            'nominal_lainnya' => 125000,
        ]))->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('donasi', [
            'campaign_id' => $this->campaign->id,
            'campaign_package_id' => null,
            'package_quantity' => 1,
            'nominal' => 125000,
        ]);
    }

    public function test_package_nominal_comes_from_database_not_from_frontend(): void
    {
        $package = $this->package($this->campaign, 50000);

        $this->postJson(route('donasi.store', $this->campaign->slug), $this->payload([
            'campaign_package_id' => $package->id,
            'nominal' => 10000,            // dimanipulasi frontend
            'nominal_lainnya' => 20000,    // dimanipulasi frontend
        ]))->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('donasi', [
            'campaign_id' => $this->campaign->id,
            'campaign_package_id' => $package->id,
            'nominal' => 50000,
        ]);
        $this->assertDatabaseCount('donasi', 1);
        $this->assertDatabaseHas('pembayaran', ['transaction_status' => 'pending']);
    }

    public function test_package_from_another_campaign_is_rejected(): void
    {
        $foreign = $this->package($this->otherCampaign, 50000);

        $this->postJson(route('donasi.store', $this->campaign->slug), $this->payload([
            'campaign_package_id' => $foreign->id,
        ]))->assertStatus(422)->assertJsonValidationErrors('campaign_package_id');

        $this->assertDatabaseCount('donasi', 0);
    }

    public function test_inactive_or_unknown_package_is_rejected(): void
    {
        $inactive = $this->package($this->campaign, 50000, ['is_active' => false]);

        $this->postJson(route('donasi.store', $this->campaign->slug), $this->payload([
            'campaign_package_id' => $inactive->id,
        ]))->assertStatus(422)->assertJsonValidationErrors('campaign_package_id');

        $this->postJson(route('donasi.store', $this->campaign->slug), $this->payload([
            'campaign_package_id' => 999999,
        ]))->assertStatus(422)->assertJsonValidationErrors('campaign_package_id');

        $this->assertDatabaseCount('donasi', 0);
    }

    public function test_regular_donation_without_package_is_unaffected(): void
    {
        $this->campaign->update(['enable_custom_nominal' => true]);
        $this->package($this->campaign, 50000);

        $this->postJson(route('donasi.store', $this->campaign->slug), $this->payload([
            'nominal_lainnya' => 150000,
        ]))->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('donasi', [
            'campaign_id' => $this->campaign->id,
            'campaign_package_id' => null,
            'nominal' => 150000,
        ]);
    }

    public function test_custom_amount_still_respects_campaign_minimum(): void
    {
        $this->postJson(route('donasi.store', $this->campaign->slug), $this->payload([
            'nominal_lainnya' => 5000,
        ]))->assertStatus(422);

        $this->assertDatabaseCount('donasi', 0);
    }
}
