<?php

namespace Tests\Feature;

use App\Models\AnalyticsEvent;
use App\Models\Campaign;
use App\Models\Donasi;
use App\Models\Kategori;
use App\Models\PaymentChannel;
use App\Models\Pembayaran;
use App\Models\Penggalang_Dana;
use App\Models\User;
use App\Services\Analytics\AnalyticsReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\KategoriSeeder::class);
        $this->seed(\Database\Seeders\PaymentGatewaySeeder::class);
        $this->seed(\Database\Seeders\PaymentChannelSeeder::class);
    }

    private function campaign(): Campaign
    {
        $user = User::factory()->create();
        $rand = uniqid();
        $pg = Penggalang_Dana::create([
            'user_id' => $user->id, 'verified_by' => $user->id, 'jenis_penggalang' => 'organisasi',
            'foto_profil' => 'p.jpg', 'nama_penggalang' => 'Yayasan ' . $rand, 'email' => "y_$rand@example.com",
            'no_telepon' => '08' . rand(100000000, 999999999), 'alamat' => 'Jakarta', 'status' => 'approved',
        ]);

        return Campaign::create([
            'penggalang_dana_id' => $pg->id, 'kategori_id' => Kategori::first()->id, 'thumbnail' => 't.jpg',
            'judul' => 'Campaign ' . $rand, 'slug' => 'campaign-' . $rand, 'deskripsi' => 'Deskripsi',
            'tanggal_mulai' => now(), 'tanggal_berakhir' => now()->addDays(30), 'target_donasi' => 1000000,
            'status' => 'approved', 'is_active' => true, 'minimal_donasi' => 5000,
        ]);
    }

    private function payment(Campaign $c, string $status = 'pending', array $donasi = []): Pembayaran
    {
        $d = Donasi::create(array_merge([
            'campaign_id' => $c->id, 'nama_donatur' => 'Rahasia Donatur', 'email' => 'rahasia@example.com',
            'no_hp' => '0811111111', 'nominal' => 50000, 'is_anonim' => false,
        ], $donasi));

        return Pembayaran::create([
            'donasi_id' => $d->id, 'payment_channel_id' => PaymentChannel::first()->id,
            'order_id' => 'OB-' . uniqid(), 'transaction_status' => $status,
            'paid_at' => $status === 'settlement' ? now() : null,
        ]);
    }

    private function visit(string $uri, array $cookies = [])
    {
        return $this->withCookies($cookies)->withHeader('User-Agent', self::UA)->get($uri);
    }

    public function test_migration_is_additive_and_has_no_personal_columns(): void
    {
        $cols = Schema::getColumnListing('analytics_events');
        foreach (['ip', 'ip_address', 'email', 'no_hp', 'nama_donatur', 'user_id'] as $forbidden) {
            $this->assertNotContains($forbidden, $cols);
        }
    }

    public function test_public_page_view_is_recorded_with_pseudonymous_identity(): void
    {
        $this->visit('/')->assertOk();

        $event = AnalyticsEvent::where('event_type', 'page_view')->first();
        $this->assertNotNull($event);
        $this->assertSame(64, strlen($event->visitor_id)); // HMAC, bukan cookie mentah
        $this->assertSame(64, strlen($event->session_id));
    }

    public function test_campaign_view_records_campaign_and_unique_visitor_is_stable_across_requests(): void
    {
        $c = $this->campaign();

        $first = $this->visit('/campaign/' . $c->slug);
        $first->assertOk();
        $vid = collect($first->headers->getCookies())->first(fn ($k) => $k->getName() === 'ob_vid');
        $this->assertNotNull($vid, 'cookie visitor harus dibuat');

        // Cookie dikirim ulang (nilai mentah sudah dienkripsi oleh Laravel; di test kita kirim nilai tidak terenkripsi)
        $raw = bin2hex(random_bytes(16));
        $this->visit('/campaign/' . $c->slug, ['ob_vid' => $raw, 'ob_sid' => $raw]);
        $this->visit('/campaign/' . $c->slug, ['ob_vid' => $raw, 'ob_sid' => $raw]);

        $this->assertSame(2, AnalyticsEvent::where('event_type', 'campaign_view')->where('campaign_id', $c->id)
            ->whereIn('visitor_id', [hash_hmac('sha256', $raw, config('app.key'))])->count());
        $this->assertSame(1, AnalyticsEvent::where('event_type', 'campaign_view')
            ->where('visitor_id', hash_hmac('sha256', $raw, config('app.key')))->distinct()->count('visitor_id'));
    }

    public function test_admin_bot_dnt_and_ignored_paths_are_not_counted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->withHeader('User-Agent', self::UA)->get('/')->assertOk();
        $this->assertSame(0, AnalyticsEvent::count(), 'traffic admin tidak boleh dihitung');

        auth()->logout();
        $this->withHeader('User-Agent', 'Googlebot/2.1')->get('/');
        $this->withHeaders(['User-Agent' => self::UA, 'DNT' => '1'])->get('/');
        $this->visit('/admin/dashboard'); // redirect ke login, bukan traffic publik
        $this->assertSame(0, AnalyticsEvent::count());
    }

    public function test_failed_or_non_html_responses_are_not_recorded(): void
    {
        $this->visit('/halaman-yang-tidak-ada-123/xyz')->assertNotFound();
        $this->assertSame(0, AnalyticsEvent::count());
    }

    public function test_beacon_records_click_only_for_known_campaign_and_validates_event(): void
    {
        $c = $this->campaign();

        $this->withHeader('User-Agent', self::UA)->post('/analytics/event', ['event' => 'donation_confirmed', 'campaign' => $c->slug])
            ->assertSessionHasErrors('event');
        $this->withHeader('User-Agent', self::UA)->post('/analytics/event', ['event' => 'payment_proof_submitted', 'campaign' => $c->slug])
            ->assertSessionHasErrors('event');
        $this->assertSame(0, AnalyticsEvent::count(), 'browser tidak boleh mengklaim event pembayaran');

        $this->withHeader('User-Agent', self::UA)->post('/analytics/event', ['event' => 'donate_button_click', 'campaign' => 'slug-tidak-ada'])->assertNoContent();
        $this->assertSame(0, AnalyticsEvent::count());

        $this->withHeader('User-Agent', self::UA)->post('/analytics/event', ['event' => 'donate_button_click', 'campaign' => $c->slug])->assertNoContent();
        $this->assertSame(1, AnalyticsEvent::where('event_type', 'donate_button_click')->where('campaign_id', $c->id)->count());
    }

    public function test_beacon_is_rate_limited(): void
    {
        $c = $this->campaign();
        $last = null;
        for ($i = 0; $i < 62; $i++) {
            $last = $this->withHeader('User-Agent', self::UA)->post('/analytics/event', ['event' => 'donate_button_click', 'campaign' => $c->slug]);
        }
        $last->assertStatus(429);
    }

    public function test_payment_events_are_server_side_and_deduplicated(): void
    {
        $c = $this->campaign();
        $p = $this->payment($c);

        $this->assertSame(1, AnalyticsEvent::where('event_type', 'donation_checkout_started')->where('pembayaran_id', $p->id)->count());
        $this->assertSame(0, AnalyticsEvent::where('event_type', 'donation_confirmed')->count(), 'pending belum terkonfirmasi');

        $p->update(['transaction_status' => 'settlement', 'paid_at' => now()]);
        $this->assertSame(1, AnalyticsEvent::where('event_type', 'donation_confirmed')->count());

        // Webhook retry: status sama / ditulis ulang tidak menggandakan hitungan.
        $p->update(['transaction_status' => 'pending']);
        $p->update(['transaction_status' => 'settlement']);
        $p->update(['transaction_status' => 'settlement', 'payment_type' => 'qris']);
        $this->assertSame(1, AnalyticsEvent::where('event_type', 'donation_confirmed')->where('pembayaran_id', $p->id)->count());
    }

    public function test_failed_or_expired_payment_never_records_confirmed(): void
    {
        $c = $this->campaign();
        $p = $this->payment($c);
        $p->update(['transaction_status' => 'expired']);
        $this->assertSame(0, AnalyticsEvent::where('event_type', 'donation_confirmed')->count());
    }

    public function test_proof_event_only_after_proof_is_saved(): void
    {
        $c = $this->campaign();
        $p = $this->payment($c);
        $p->update(['payment_type' => 'manual_transfer']);
        $this->assertSame(0, AnalyticsEvent::where('event_type', 'payment_proof_submitted')->count());

        $p->update(['bukti_transfer' => 'bukti/abc.jpg']);
        $this->assertSame(1, AnalyticsEvent::where('event_type', 'payment_proof_submitted')->count());
    }

    public function test_confirmed_event_inherits_visitor_from_checkout_without_cookie(): void
    {
        $c = $this->campaign();
        $p = $this->payment($c);
        $hash = hash_hmac('sha256', 'visitor-asli', config('app.key'));
        AnalyticsEvent::where('event_type', 'donation_checkout_started')->where('pembayaran_id', $p->id)
            ->update(['visitor_id' => $hash, 'session_id' => $hash]);

        // Webhook: tidak ada cookie/visitor pada request, atribusi diwarisi dari event checkout.
        $p->update(['transaction_status' => 'settlement']);

        $confirmed = AnalyticsEvent::where('event_type', 'donation_confirmed')->first();
        $this->assertSame($c->id, (int) $confirmed->campaign_id);
        $this->assertSame($hash, $confirmed->visitor_id);
    }

    public function test_analytics_never_stores_donor_personal_data(): void
    {
        $c = $this->campaign();
        $p = $this->payment($c, 'settlement');
        $dump = json_encode(AnalyticsEvent::all()->toArray());

        foreach (['rahasia@example.com', '0811111111', 'Rahasia Donatur'] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }
    }

    public function test_analytics_failure_does_not_break_payment(): void
    {
        Schema::drop('analytics_events');
        $c = $this->campaign();
        $p = $this->payment($c, 'settlement');
        $this->assertSame('settlement', $p->fresh()->transaction_status);
    }

    public function test_can_be_disabled_by_config(): void
    {
        config(['analytics.enabled' => false]);
        $this->visit('/');
        $this->payment($this->campaign());
        $this->assertSame(0, AnalyticsEvent::count());
    }

    public function test_prune_command_respects_retention(): void
    {
        AnalyticsEvent::create(['event_type' => 'page_view', 'occurred_at' => now()->subDays(500)]);
        AnalyticsEvent::create(['event_type' => 'page_view', 'occurred_at' => now()->subDays(5)]);
        $this->artisan('analytics:prune')->assertSuccessful();
        $this->assertSame(1, AnalyticsEvent::count());
    }

    public function test_report_uses_real_data_and_reports_no_history_before_tracking(): void
    {
        $report = (new AnalyticsReport(30))->build();
        $this->assertNull($report['tracking_since']);
        $this->assertFalse($report['traffic']['has_data']);
        $this->assertFalse($report['funnel']['has_data']);
        $this->assertSame([], $report['insights']);
        $this->assertNull($report['donations']['amount_growth']);
    }

    public function test_report_aggregates_donations_donors_and_funnel(): void
    {
        $c = $this->campaign();
        $this->payment($c, 'settlement', ['nominal' => 100000, 'email' => 'a@example.com']);
        $this->payment($c, 'settlement', ['nominal' => 50000, 'email' => 'A@example.com']);   // donatur sama (case-insensitive)
        $this->payment($c, 'settlement', ['nominal' => 25000, 'email' => 'b@example.com']);
        $this->payment($c, 'pending');
        $this->payment($c, 'expired');

        $r = (new AnalyticsReport(30))->build();

        $this->assertSame(3, $r['donations']['current']['count']);
        $this->assertSame(175000, $r['donations']['current']['amount']);
        $this->assertSame(2, $r['donors']['unique']);
        $this->assertSame(1, $r['donors']['repeat']);
        $this->assertSame(1.5, $r['donors']['frequency']);
        $this->assertSame(58333, $r['donors']['average_donation']);
        $this->assertSame(1, $r['donations']['pending_now']);

        $stages = collect($r['funnel']['stages'])->keyBy('key');
        $this->assertSame(5, $stages['checkout']['value']);
        $this->assertSame(3, $stages['confirmed']['value']);
        $this->assertSame(60.0, $stages['confirmed']['step_rate']);
        $this->assertNull($stages['clicks']['step_rate']);
        $this->assertSame($c->judul, $r['campaigns']['top_amount']->first()['title']);
    }

    public function test_conversion_rate_needs_minimum_views(): void
    {
        $c = $this->campaign();
        $this->payment($c, 'settlement');
        for ($i = 0; $i < 3; $i++) {
            AnalyticsEvent::create(['event_type' => 'campaign_view', 'campaign_id' => $c->id, 'visitor_id' => "v$i", 'session_id' => "s$i", 'occurred_at' => now()]);
        }
        $r = (new AnalyticsReport(30))->build();
        $this->assertNull($r['campaigns']['top_visits']->first()['conversion']);

        for ($i = 3; $i < 25; $i++) {
            AnalyticsEvent::create(['event_type' => 'campaign_view', 'campaign_id' => $c->id, 'visitor_id' => "v$i", 'session_id' => "s$i", 'occurred_at' => now()]);
        }
        $r = (new AnalyticsReport(30))->build();
        $this->assertSame(4.0, $r['campaigns']['top_conversion']->first()['conversion']); // 1 donasi / 25 visitor
    }

    public function test_dashboard_renders_for_admin_with_and_without_data_and_is_query_bounded(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/admin/dashboard')->assertOk();

        $c = $this->campaign();
        for ($i = 0; $i < 15; $i++) {
            $this->payment($c, $i % 2 ? 'settlement' : 'pending');
        }

        \DB::enableQueryLog();
        $this->actingAs($admin)->get('/admin/dashboard?range=90')->assertOk()->assertSee('Tracking aktif');
        $queries = count(\DB::getQueryLog());
        // Jumlah query tidak boleh tumbuh sebanding jumlah transaksi/campaign (tidak ada N+1).
        $this->assertLessThan(70, $queries, "Dashboard memakai $queries query");
    }

    public function test_dashboard_shows_action_queue_and_recent_activity_without_donor_pii(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $c = $this->campaign();
        $p = $this->payment($c);
        $p->update(['bukti_transfer' => 'bukti/x.jpg']);
        $this->payment($c, 'settlement');

        $res = $this->actingAs($admin)->get('/admin/dashboard')->assertOk();
        $res->assertSee('Perlu tindakan Anda')->assertSee('Bukti transfer menunggu verifikasi')
            ->assertSee('Aktivitas transaksi terbaru')->assertSee($c->judul);
        $res->assertDontSee('rahasia@example.com')->assertDontSee('Rahasia Donatur');
    }

    public function test_dashboard_invalid_range_falls_back_safely(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/admin/dashboard?range=abc')->assertOk()->assertSee('30 hari');
    }

    public function test_public_profile_does_not_show_internal_fundraising_totals(): void
    {
        $c = $this->campaign();
        $this->payment($c, 'settlement', ['nominal' => 70000]);
        $this->payment($c, 'pending', ['nominal' => 999000]);

        $res = $this->get('/penggalang/' . $c->penggalang_dana_id)->assertOk();
        $res->assertDontSee('terkumpul dari')->assertDontSee('1 campaign')->assertDontSee('999.000');
    }

    public function test_dashboard_is_still_admin_only(): void
    {
        $this->get('/admin/dashboard')->assertRedirect();
        $user = User::factory()->create(['role' => 'user']);
        $this->actingAs($user)->get('/admin/dashboard')->assertForbidden();
    }

    public function test_campaign_that_dropped_to_zero_is_listed_as_declining(): void
    {
        $c = $this->campaign();
        $this->payment($c, 'settlement')->forceFill(['paid_at' => now()->subDays(40)])->saveQuietly();
        \App\Models\AnalyticsEvent::query()->delete();

        $report = (new \App\Services\Analytics\AnalyticsReport(30))->build();

        $this->assertSame([$c->id], $report['campaigns']['declining']->pluck('id')->all());
    }
}
