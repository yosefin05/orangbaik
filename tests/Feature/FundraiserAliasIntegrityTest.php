<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Campaign_Fundraiser;
use App\Models\Campaign_Fundraiser_Alias;
use App\Models\Campaign_Url_Alias;
use App\Models\Donasi;
use App\Models\Kategori;
use App\Models\Pembayaran;
use App\Models\PaymentChannel;
use App\Models\PaymentGateway;
use App\Models\Penggalang_Dana;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Audit coverage for fundraiser registration, alias uniqueness across alias
 * types, and referral attribution (/makan -> /beasiswa-yatim-dhuafa/yosi-2 -> donation).
 */
class FundraiserAliasIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private Kategori $kategori;
    private PaymentChannel $channel;
    private Campaign $campaign;
    private User $yosi;
    private Campaign_Fundraiser $fundraiser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kategori = Kategori::create(['nama_kategori' => 'Pendidikan', 'slug' => 'pendidikan']);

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

        $this->campaign = $this->makeCampaign('Beasiswa Yatim Dhuafa', 'beasiswa-yatim-dhuafa');

        $this->yosi = User::factory()->create(['name' => 'Yosi', 'email_verified_at' => now()]);
        $this->fundraiser = Campaign_Fundraiser::create([
            'campaign_id' => $this->campaign->id,
            'user_id' => $this->yosi->id,
            'alias' => 'yosi-2',
            'short_alias' => 'makan',
            'status' => 'active',
        ]);
    }

    private function makeCampaign(string $judul, ?string $customSlug = null): Campaign
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $penggalang = Penggalang_Dana::create([
            'user_id' => $owner->id,
            'verified_by' => $admin->id,
            'jenis_penggalang' => 'organisasi',
            'foto_profil' => 'profil.jpg',
            'nama_penggalang' => 'Yayasan ' . $judul,
            'email' => str($judul)->slug() . '@example.com',
            'no_telepon' => '0812' . random_int(10000000, 99999999),
            'alamat' => 'Surabaya',
            'status' => 'approved',
        ]);

        return Campaign::create([
            'penggalang_dana_id' => $penggalang->id,
            'kategori_id' => $this->kategori->id,
            'thumbnail' => 'thumb.jpg',
            'judul' => $judul,
            'slug' => str($judul)->slug()->toString(),
            'custom_slug' => $customSlug,
            'deskripsi' => 'Deskripsi',
            'tanggal_mulai' => now()->subDay(),
            'tanggal_berakhir' => now()->addDays(30),
            'target_donasi' => 10000000,
            'minimal_donasi' => 10000,
            'enable_custom_nominal' => true,
            'is_active' => true,
            'campaign_type' => 'regular',
            'approval_status' => 'approved',
        ]);
    }

    private function donate(Campaign $campaign, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('donasi.store', $campaign->slug), array_merge([
            'payment_channel_id' => $this->channel->id,
            'sapaan' => 'Kak',
            'nominal_lainnya' => 50000,
            'nama_donatur' => 'Donatur Baik',
            'no_hp' => '081299998888',
        ], $extra));
    }

    private function settle(Donasi $donasi): void
    {
        Pembayaran::create([
            'donasi_id' => $donasi->id,
            'payment_channel_id' => $this->channel->id,
            'payment_gateway_id' => $this->channel->payment_gateway_id,
            'payment_token' => (string) \Illuminate\Support\Str::uuid(),
            'order_id' => 'ORD-SETTLED-' . $donasi->id,
            'payment_type' => 'transfer',
            'transaction_status' => 'settlement',
        ]);
    }

    // ------------------------------------------------------------------
    // Duplicate registration and unique indexes
    // ------------------------------------------------------------------

    public function test_second_registration_for_same_campaign_never_creates_another_record(): void
    {
        $this->actingAs($this->yosi)
            ->post(route('fundraiser.store', $this->campaign->slug))
            ->assertSessionHas('error');

        $this->assertSame(1, Campaign_Fundraiser::where('campaign_id', $this->campaign->id)
            ->where('user_id', $this->yosi->id)->count());
    }

    public function test_schema_enforces_unique_user_per_campaign_alias_and_short_alias(): void
    {
        $other = User::factory()->create();

        foreach ([
            ['user_id' => $this->yosi->id, 'alias' => 'beda-1', 'short_alias' => 'beda-1', 'referral_code' => 'REF-DUP-USER'],
            ['user_id' => $other->id, 'alias' => 'yosi-2', 'short_alias' => 'beda-2', 'referral_code' => 'REF-DUP-ALIAS'],
            ['user_id' => $other->id, 'alias' => 'beda-3', 'short_alias' => 'makan', 'referral_code' => 'REF-DUP-SHORT'],
        ] as $row) {
            try {
                DB::table('campaign_fundraiser')->insert($row + [
                    'campaign_id' => $this->campaign->id,
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->fail('Duplicate row was accepted: ' . json_encode($row));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(1, Campaign_Fundraiser::count());
    }

    public function test_concurrent_alias_collision_returns_a_validation_error_not_a_server_error(): void
    {
        $rival = User::factory()->create();
        $joiner = User::factory()->create(['email_verified_at' => now()]);
        $fired = false;

        // A second request commits the same alias right after this request's uniqueness
        // check passed and before its INSERT. Inserting from the query listener (i.e. outside
        // the controller's transaction) keeps the rival row, as a real committed request would.
        DB::listen(function ($query) use (&$fired, $rival) {
            if (
                $fired
                || !str_contains($query->sql, 'from "campaign_fundraiser" where "alias" = ?')
                || !in_array('rebutan', $query->bindings, true)
            ) {
                return;
            }

            $fired = true;
            DB::table('campaign_fundraiser')->insert([
                'campaign_id' => $this->campaign->id,
                'user_id' => $rival->id,
                'referral_code' => 'REF-RIVAL01',
                'alias' => 'rebutan',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->actingAs($joiner)
            ->from('/campaign/' . $this->campaign->slug)
            ->post(route('fundraiser.store', $this->campaign->slug), ['alias' => 'rebutan'])
            ->assertRedirect()
            ->assertSessionHasErrors('alias');

        $this->assertTrue($fired, 'The rival request was never simulated, so this test proved nothing.');
        $this->assertSame(1, Campaign_Fundraiser::where('alias', 'rebutan')->count());
        $this->assertSame(0, Campaign_Fundraiser::where('user_id', $joiner->id)->count());
    }

    // ------------------------------------------------------------------
    // Leaving as fundraiser must not destroy history
    // ------------------------------------------------------------------

    public function test_leaving_deactivates_instead_of_deleting_and_keeps_attribution_and_alias_history(): void
    {
        $donasi = Donasi::create([
            'campaign_id' => $this->campaign->id,
            'fundraiser_id' => $this->fundraiser->id,
            'nama_donatur' => 'Donatur Lama',
            'no_hp' => '08111111111',
            'nominal' => 75000,
            'is_anonim' => false,
        ]);
        $this->settle($donasi);
        Campaign_Fundraiser_Alias::create([
            'campaign_fundraiser_id' => $this->fundraiser->id,
            'alias' => 'makan-lama',
            'alias_type' => 'short',
        ]);

        $this->actingAs($this->yosi)
            ->delete(route('fundraiser.destroy', $this->campaign->getRouteSlug()))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('campaign_fundraiser', ['id' => $this->fundraiser->id, 'status' => 'inactive']);
        $this->assertSame($this->fundraiser->id, $donasi->fresh()->fundraiser_id);
        $this->assertDatabaseHas('campaign_fundraiser_alias', ['alias' => 'makan-lama']);

        // Aliases of the inactive record stay reserved against other people.
        $newcomer = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($newcomer)
            ->post(route('fundraiser.store', $this->campaign->slug), ['alias' => 'yosi-2'])
            ->assertSessionHasErrors('alias');

        // Links of an inactive fundraiser stop working and stop attributing.
        $this->get('/makan')->assertNotFound();
        $this->get('/beasiswa-yatim-dhuafa/yosi-2')->assertNotFound();
    }

    public function test_rejoining_after_leaving_reactivates_the_same_record_with_the_same_codes(): void
    {
        $code = $this->fundraiser->referral_code;

        $this->actingAs($this->yosi)->delete(route('fundraiser.destroy', $this->campaign->getRouteSlug()));
        $this->actingAs($this->yosi)->post(route('fundraiser.store', $this->campaign->slug))
            ->assertSessionHas('success');

        $this->assertSame(1, Campaign_Fundraiser::where('user_id', $this->yosi->id)->count());
        $fresh = $this->fundraiser->fresh();
        $this->assertSame('active', $fresh->status);
        $this->assertSame($code, $fresh->referral_code);
        $this->assertSame('yosi-2', $fresh->alias);
        $this->assertSame('makan', $fresh->short_alias);
    }

    // ------------------------------------------------------------------
    // Cross-type alias collisions
    // ------------------------------------------------------------------

    private function customSlugErrors(string $slug, ?int $ignoreId = null): array
    {
        return Validator::make(['custom_slug' => $slug], [
            'custom_slug' => Campaign::customSlugRules($ignoreId),
        ])->errors()->get('custom_slug');
    }

    public function test_campaign_custom_url_cannot_take_an_active_or_historic_short_alias(): void
    {
        $this->assertNotEmpty($this->customSlugErrors('makan'), 'active short alias must be reserved');

        Campaign_Fundraiser_Alias::create([
            'campaign_fundraiser_id' => $this->fundraiser->id,
            'alias' => 'makan-lama',
            'alias_type' => 'short',
        ]);
        $this->assertNotEmpty($this->customSlugErrors('makan-lama'), 'retired short alias must stay reserved');

        $this->assertEmpty($this->customSlugErrors('slug-yang-bebas'));
    }

    public function test_campaign_custom_url_cannot_reuse_another_campaigns_retired_url_but_owner_may_reclaim_it(): void
    {
        $other = $this->makeCampaign('Campaign Lain', 'campaign-lain');
        Campaign_Url_Alias::create(['campaign_id' => $other->id, 'custom_slug' => 'url-lama-lain']);

        $this->assertNotEmpty($this->customSlugErrors('url-lama-lain', $this->campaign->id));
        $this->assertEmpty($this->customSlugErrors('url-lama-lain', $other->id));
    }

    public function test_short_alias_rules_reject_every_namespace_it_could_collide_with(): void
    {
        $other = $this->makeCampaign('Campaign Lain', 'url-aktif');
        Campaign_Url_Alias::create(['campaign_id' => $other->id, 'custom_slug' => 'url-lama']);
        $rival = User::factory()->create();
        $rivalFundraiser = Campaign_Fundraiser::create([
            'campaign_id' => $other->id, 'user_id' => $rival->id, 'alias' => 'alias-rival', 'short_alias' => 'pendek-rival',
        ]);

        $rules = Campaign_Fundraiser::shortAliasRules($this->fundraiser->id);
        $errorsFor = fn (string $v) => Validator::make(['short_alias' => $v], ['short_alias' => $rules])->errors()->get('short_alias');

        foreach (['alias-rival', 'pendek-rival', 'url-aktif', 'url-lama', 'beasiswa-yatim-dhuafa', 'login', 'ajak'] as $taken) {
            $this->assertNotEmpty($errorsFor($taken), "'$taken' must be rejected as short alias");
        }
        $this->assertEmpty($errorsFor('makan'), 'owner keeps own short alias');
        $this->assertEmpty($errorsFor('bebas-banget'));
        $this->assertNotNull($rivalFundraiser->id);
    }

    public function test_root_url_resolves_to_the_correct_owner_and_never_to_another_fundraiser(): void
    {
        $other = $this->makeCampaign('Campaign Lain', 'campaign-lain');
        $rival = User::factory()->create();
        Campaign_Fundraiser::create([
            'campaign_id' => $other->id, 'user_id' => $rival->id, 'alias' => 'yosi-3', 'short_alias' => 'sembako',
        ]);

        $this->get('/makan')->assertRedirect($this->fundraiser->referral_url);
        $this->assertStringEndsWith('/beasiswa-yatim-dhuafa/yosi-2', $this->fundraiser->referral_url);

        // Same alias string under the wrong campaign must not resolve to a fundraiser of another campaign.
        $this->get('/campaign-lain/yosi-2')->assertNotFound();
        $this->get('/beasiswa-yatim-dhuafa/yosi-3')->assertNotFound();
    }

    public function test_changed_short_alias_keeps_legacy_apk_link_attributing_when_it_overlaps_campaign_url(): void
    {
        $this->fundraiser->update(['short_alias' => 'sedekahmakan']);
        DB::table('campaign')->where('id', $this->campaign->id)->update([
            'custom_slug' => 'sedekahmakan',
        ]);

        $this->actingAs($this->yosi)
            ->patch(route('fundraiser.alias.update', $this->fundraiser), ['short_alias' => 'rian-makan'])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('campaign_fundraiser_alias', [
            'campaign_fundraiser_id' => $this->fundraiser->id,
            'alias' => 'sedekahmakan',
            'alias_type' => 'short',
        ]);

        $referralUrl = $this->fundraiser->fresh()->referral_url;
        $this->get('/sedekahmakan')->assertRedirect($referralUrl);
        $this->get('/rian-makan')->assertRedirect($referralUrl);
        $this->get($referralUrl)->assertOk();

        $this->assertSame(
            $this->fundraiser->referral_code,
            session('campaign_referral.' . $this->campaign->id)
        );

        $this->get(route('donasi.create', $this->campaign->slug))
            ->assertOk()
            ->assertSee('name="ref" value="' . $this->fundraiser->referral_code . '"', false);

        $this->donate($this->campaign)->assertOk();
        $this->assertDatabaseHas('donasi', [
            'campaign_id' => $this->campaign->id,
            'fundraiser_id' => $this->fundraiser->id,
        ]);
    }

    // ------------------------------------------------------------------
    // Referral -> donation attribution
    // ------------------------------------------------------------------

    public function test_referral_survives_from_short_link_to_checkout_form_and_is_saved_once(): void
    {
        $this->get('/makan')->assertRedirect($this->fundraiser->referral_url);
        $this->get($this->fundraiser->referral_url)->assertOk();
        $this->assertSame(
            $this->fundraiser->referral_code,
            session('campaign_referral.' . $this->campaign->id)
        );

        $this->get(route('donasi.create', $this->campaign->slug))
            ->assertOk()
            ->assertSee('name="ref" value="' . $this->fundraiser->referral_code . '"', false);

        $this->donate($this->campaign)->assertOk()->assertJson(['success' => true]);

        $this->assertSame(1, Donasi::where('campaign_id', $this->campaign->id)->count());
        $this->assertDatabaseHas('donasi', [
            'campaign_id' => $this->campaign->id,
            'fundraiser_id' => $this->fundraiser->id,
            'nominal' => 50000,
        ]);
        $this->assertSame(1, Pembayaran::count());
    }

    public function test_hidden_ref_field_attributes_the_donation_even_without_session(): void
    {
        $this->donate($this->campaign, ['ref' => $this->fundraiser->referral_code])->assertOk();

        $this->assertDatabaseHas('donasi', ['fundraiser_id' => $this->fundraiser->id]);
    }

    public function test_donation_without_referral_is_not_claimed_by_any_fundraiser(): void
    {
        $this->donate($this->campaign)->assertOk();

        $this->assertDatabaseHas('donasi', ['campaign_id' => $this->campaign->id, 'fundraiser_id' => null]);
        $this->get(route('donasi.create', $this->campaign->slug))
            ->assertOk()
            ->assertDontSee('name="ref"', false);
    }

    public function test_referral_never_attributes_across_campaigns_or_for_inactive_fundraisers(): void
    {
        $other = $this->makeCampaign('Campaign Lain', 'campaign-lain');

        $this->donate($other, ['ref' => $this->fundraiser->referral_code])->assertOk();
        $this->assertDatabaseHas('donasi', ['campaign_id' => $other->id, 'fundraiser_id' => null]);

        $this->fundraiser->update(['status' => 'inactive']);
        $this->donate($this->campaign, ['ref' => $this->fundraiser->referral_code])->assertOk();
        $this->assertDatabaseHas('donasi', ['campaign_id' => $this->campaign->id, 'fundraiser_id' => null]);
    }

    // ------------------------------------------------------------------
    // Dashboard
    // ------------------------------------------------------------------

    public function test_dashboard_counts_only_settlement_and_lists_each_active_fundraiser(): void
    {
        $second = $this->makeCampaign('Campaign Kedua');
        $secondFundraiser = Campaign_Fundraiser::create([
            'campaign_id' => $second->id, 'user_id' => $this->yosi->id, 'alias' => 'yosi-kedua',
        ]);

        $settled = Donasi::create([
            'campaign_id' => $this->campaign->id, 'fundraiser_id' => $this->fundraiser->id,
            'nama_donatur' => 'A', 'no_hp' => '08111111111', 'nominal' => 120000, 'is_anonim' => false,
        ]);
        $this->settle($settled);
        $pending = Donasi::create([
            'campaign_id' => $this->campaign->id, 'fundraiser_id' => $this->fundraiser->id,
            'nama_donatur' => 'B', 'no_hp' => '08122222222', 'nominal' => 999000, 'is_anonim' => false,
        ]);
        Pembayaran::create([
            'donasi_id' => $pending->id, 'payment_channel_id' => $this->channel->id,
            'payment_gateway_id' => $this->channel->payment_gateway_id,
            'payment_token' => (string) \Illuminate\Support\Str::uuid(), 'order_id' => 'ORD-PENDING',
            'payment_type' => 'transfer', 'transaction_status' => 'pending',
        ]);

        $this->actingAs($this->yosi)
            ->get(route('fundraiser.dashboard'))
            ->assertOk()
            ->assertSee('Rp 120.000')
            ->assertDontSee('999.000')
            ->assertSee('Beasiswa Yatim Dhuafa')
            ->assertSee('Campaign Kedua')
            ->assertSee('yosi-2')
            ->assertSee('yosi-kedua')
            ->assertSee('/makan')
            ->assertSee('data-copy-link', false)
            ->assertSee('Berhenti ikut');

        $this->assertNotNull($secondFundraiser->id);
    }

    public function test_dashboard_shows_empty_state_without_active_fundraiser_and_hides_inactive_ones(): void
    {
        $this->fundraiser->update(['status' => 'inactive']);

        $this->actingAs($this->yosi)
            ->get(route('fundraiser.dashboard'))
            ->assertOk()
            ->assertSee('Belum ada campaign')
            ->assertDontSee('Berhenti jadi fundraiser');
    }


    public function test_profile_keeps_regular_user_layout_without_fundraiser_statistics(): void
    {
        $ordinaryUser = User::factory()->create(['name' => 'Pengguna Biasa']);

        $this->actingAs($ordinaryUser)
            ->get('/profil')
            ->assertOk()
            ->assertSee('Informasi Pribadi')
            ->assertSee('Ubah Profil')
            ->assertSee('Total donasi')
            ->assertSee('Campaign didukung')
            ->assertDontSee('Ruang Fundraiser')
            ->assertDontSee('Donasi terkumpul');
    }

    public function test_profile_shows_personal_donation_and_active_fundraiser_statistics_separately(): void
    {
        $personalDonationOne = Donasi::create([
            'campaign_id' => $this->campaign->id,
            'user_id' => $this->yosi->id,
            'nama_donatur' => 'Donasi Pribadi Satu',
            'no_hp' => '08111111111',
            'nominal' => 30000,
            'is_anonim' => false,
        ]);
        $this->settle($personalDonationOne);

        $supportedCampaign = $this->makeCampaign('Campaign yang Didukung');
        $personalDonationTwo = Donasi::create([
            'campaign_id' => $supportedCampaign->id,
            'user_id' => $this->yosi->id,
            'nama_donatur' => 'Donasi Pribadi Dua',
            'no_hp' => '08111111112',
            'nominal' => 30000,
            'is_anonim' => false,
        ]);
        $this->settle($personalDonationTwo);

        $settled = Donasi::create([
            'campaign_id' => $this->campaign->id,
            'fundraiser_id' => $this->fundraiser->id,
            'nama_donatur' => 'Donatur Aktif',
            'no_hp' => '08111111111',
            'nominal' => 125000,
            'is_anonim' => false,
        ]);
        $this->settle($settled);

        $inactiveCampaign = $this->makeCampaign('Campaign Nonaktif Fundraiser');
        $inactiveFundraiser = Campaign_Fundraiser::create([
            'campaign_id' => $inactiveCampaign->id,
            'user_id' => $this->yosi->id,
            'alias' => 'yosi-nonaktif',
            'status' => 'inactive',
        ]);
        $inactiveDonation = Donasi::create([
            'campaign_id' => $inactiveCampaign->id,
            'fundraiser_id' => $inactiveFundraiser->id,
            'nama_donatur' => 'Donatur Lama',
            'no_hp' => '08122222222',
            'nominal' => 900000,
            'is_anonim' => false,
        ]);
        $this->settle($inactiveDonation);

        $this->actingAs($this->yosi)
            ->get('/profil')
            ->assertOk()
            ->assertSee('Informasi Pribadi')
            ->assertSee('Total donasi')
            ->assertSee('Rp60.000')
            ->assertSee('Campaign didukung')
            ->assertSee('>2</strong>', false)
            // Fundraiser summary intentionally stays compact; details live in its dashboard.
            ->assertSee('Perolehan fundraiser')
            ->assertSee('Rp125.000')
            ->assertDontSee('Rp1.025.000');
    }

    public function test_campaign_detail_lists_only_active_fundraisers_for_that_campaign(): void
    {
        $activeName = $this->yosi->name;
        $otherCampaign = $this->makeCampaign('Campaign Fundraiser Lain');
        $otherCampaignUser = User::factory()->create(['name' => 'Fundraiser Campaign Lain']);
        Campaign_Fundraiser::create([
            'campaign_id' => $otherCampaign->id,
            'user_id' => $otherCampaignUser->id,
            'alias' => 'fundraiser-campaign-lain',
            'status' => 'active',
        ]);

        $inactiveUser = User::factory()->create(['name' => 'Fundraiser Sudah Nonaktif']);
        Campaign_Fundraiser::create([
            'campaign_id' => $this->campaign->id,
            'user_id' => $inactiveUser->id,
            'alias' => 'fundraiser-nonaktif',
            'status' => 'inactive',
        ]);

        $activeWithoutDonations = User::factory()->create(['name' => 'Fundraiser Aktif Tanpa Donasi']);
        Campaign_Fundraiser::create([
            'campaign_id' => $this->campaign->id,
            'user_id' => $activeWithoutDonations->id,
            'alias' => 'fundraiser-aktif-kedua',
            'status' => 'active',
        ]);

        $donation = Donasi::create([
            'campaign_id' => $this->campaign->id,
            'fundraiser_id' => $this->fundraiser->id,
            'nama_donatur' => 'Donatur Campaign',
            'no_hp' => '08133333333',
            'nominal' => 50000,
            'is_anonim' => false,
        ]);
        $this->settle($donation);

        $pendingDonation = Donasi::create([
            'campaign_id' => $this->campaign->id,
            'fundraiser_id' => $this->fundraiser->id,
            'nama_donatur' => 'Donasi Belum Berhasil',
            'no_hp' => '08133333334',
            'nominal' => 999000,
            'is_anonim' => false,
        ]);
        Pembayaran::create([
            'donasi_id' => $pendingDonation->id,
            'payment_channel_id' => $this->channel->id,
            'payment_gateway_id' => $this->channel->payment_gateway_id,
            'payment_token' => (string) \Illuminate\Support\Str::uuid(),
            'order_id' => 'ORD-PENDING-FUNDRAISER-' . $pendingDonation->id,
            'payment_type' => 'transfer',
            'transaction_status' => 'pending',
        ]);

        $this->get($this->campaign->public_url)
            ->assertOk()
            ->assertSee('Fundraiser Aktif')
            ->assertSee($activeName)
            ->assertDontSee('Fundraiser Aktif Tanpa Donasi')
            ->assertSee('Rp50.000')
            ->assertDontSee('Rp999.000')
            ->assertDontSee('Fundraiser Sudah Nonaktif')
            ->assertDontSee('Fundraiser Campaign Lain');
    }

    public function test_short_alias_opened_under_the_campaign_path_still_reaches_the_referral(): void
    {
        $this->get('/campaign/makan')->assertRedirect($this->fundraiser->fresh()->referral_url);
    }

    public function test_campaign_slug_wins_over_a_short_alias_with_the_same_name(): void
    {
        $this->makeCampaign('Makan');

        $this->get('/campaign/makan')->assertOk();
    }

    public function test_unknown_campaign_path_stays_not_found(): void
    {
        $this->get('/campaign/tidak-ada')->assertNotFound();
    }
}
