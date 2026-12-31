<?php

namespace Tests\Feature;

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
use App\Services\FonnteHistoryImportService;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AdminDonasiTest extends TestCase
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

    public function test_admin_can_view_donasi_index_with_pagination(): void
    {
        $admin = $this->createAdminUser();
        $this->createCampaignWithDonations();

        $response = $this->actingAs($admin)->get(route('admin.donasi.index'));

        $response->assertStatus(200);
        $response->assertViewIs('admin.donasi.index');
        $response->assertViewHas('donasi');
        $response->assertViewHas('totalDonasiCount', 2);
        $response->assertViewHas('totalTerkumpul', 50000);
        $response->assertViewHas('settlementCount', 1);
        $response->assertViewHas('pendingCount', 1);
        $response->assertSee('Ahmad Donatur');
        $response->assertSee('Budi Santoso');
    }

    public function test_admin_can_export_donasi_to_xlsx(): void
    {
        $admin = $this->createAdminUser();
        $this->createCampaignWithDonations();

        $response = $this->actingAs($admin)->get(route('admin.donasi.export'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('.xlsx', $response->headers->get('Content-Disposition'));

        $content = $response->getContent();
        $this->assertSame("PK\x03\x04", substr($content, 0, 4));
        $this->assertStringContainsString('ID Donasi', $content);
        $this->assertStringContainsString('Order ID', $content);
        $this->assertStringContainsString('Ahmad Donatur', $content);
        $this->assertStringContainsString('Budi Santoso', $content);
        $this->assertStringContainsString('Settlement', $content);
        $this->assertStringContainsString('Pending', $content);
    }

    public function test_admin_can_export_donasi_with_filter(): void
    {
        $admin = $this->createAdminUser();
        $this->createCampaignWithDonations();

        $response = $this->actingAs($admin)->get(route('admin.donasi.export', ['status' => 'settlement']));

        $response->assertStatus(200);

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $this->assertStringContainsString('Ahmad Donatur', $content);
        $this->assertStringNotContainsString('Budi Santoso', $content);
    }
    public function test_xlsx_export_keeps_untrusted_values_as_text_cells(): void
    {
        $admin = $this->createAdminUser();
        $campaign = $this->createCampaignWithDonations();
        $donation = Donasi::where('campaign_id', $campaign->id)->firstOrFail();

        $campaign->update([
            'judul' => '=HYPERLINK("https://example.test","campaign")',
        ]);
        $donation->update([
            'nama_donatur' => '=1+1',
            'email' => '+cmd@example.test',
            'pesan_doa' => '@SUM(1,1)',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.donasi.export'));
        $response->assertOk();

        $content = $response->getContent();
        $this->assertStringContainsString('t="inlineStr"', $content);
        $this->assertStringContainsString('=HYPERLINK', $content);
        $this->assertStringContainsString('=1+1', $content);
        $this->assertStringContainsString('+cmd@example.test', $content);
        $this->assertStringContainsString('@SUM(1,1)', $content);
        $this->assertStringNotContainsString('<f>', $content);
    }

    public function test_admin_can_filter_donations_by_payment_channel(): void
    {
        $admin = $this->createAdminUser();
        $campaign = $this->createCampaignWithDonations();
        $channels = PaymentChannel::orderBy('id')->take(2)->get();

        $this->assertCount(2, $channels);
        $pendingDonation = Donasi::where('campaign_id', $campaign->id)
            ->where('nama_donatur', 'Budi Santoso')
            ->firstOrFail();
        $pendingDonation->pembayaran()->update([
            'payment_channel_id' => $channels[1]->id,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.donasi.index', [
            'payment_channel_id' => $channels[1]->id,
        ]));

        $response->assertOk();
        $response->assertSee('Budi Santoso');
        $response->assertDontSee('Ahmad Donatur');
        $response->assertViewHas('totalDonasiCount', 1);
    }

    public function test_xlsx_export_respects_payment_channel_filter(): void
    {
        $admin = $this->createAdminUser();
        $campaign = $this->createCampaignWithDonations();
        $channels = PaymentChannel::orderBy('id')->take(2)->get();

        $this->assertCount(2, $channels);
        $pendingDonation = Donasi::where('campaign_id', $campaign->id)
            ->where('nama_donatur', 'Budi Santoso')
            ->firstOrFail();
        $pendingDonation->pembayaran()->update([
            'payment_channel_id' => $channels[1]->id,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.donasi.export', [
            'payment_channel_id' => $channels[1]->id,
        ]));

        $response->assertOk();
        $content = $response->getContent();
        $this->assertStringContainsString('Budi Santoso', $content);
        $this->assertStringNotContainsString('Ahmad Donatur', $content);
    }

    public function test_webhooks_reject_missing_or_wrong_secret(): void
    {
        config(['services.fonnte.webhook_secret' => 'rahasia-uji']);
        foreach (['status', 'incoming'] as $hook) {
            $this->postJson("/fonnte/webhook/$hook", ['id' => 1, 'sender' => '6281234567890'])->assertUnauthorized();
            $this->postJson("/fonnte/webhook/$hook?key=salah", ['id' => 1, 'sender' => '6281234567890'])->assertUnauthorized();
        }
    }

    public function test_webhook_routes_skip_csrf_verification(): void
    {
        foreach (['status', 'incoming'] as $hook) {
            $route = app('router')->getRoutes()->getByName("fonnte.webhook.$hook");
            $middleware = app('router')->gatherRouteMiddleware($route);
            $this->assertEmpty(array_filter($middleware, fn ($m) => is_string($m) && (str_contains($m, 'Csrf') || str_contains($m, 'Forgery'))));
        }
    }

    public function test_numeric_id_then_stateid_only_update_is_recorded(): void
    {
        config(['services.fonnte.webhook_secret' => 'rahasia-uji']);
        $payment = $this->sentPayment('6281234567890', ['80367170']);

        $this->postJson('/fonnte/webhook/status?key=rahasia-uji', ['id' => 80367170, 'stateid' => 'abc', 'status' => 'sent', 'state' => 'delivered'])->assertOk();
        $this->postJson('/fonnte/webhook/status?key=rahasia-uji', ['stateid' => 'abc', 'state' => 'read'])->assertOk();

        $this->assertSame('read', $payment->fresh()->whatsapp_delivery_status);
        $this->assertNotNull($payment->fresh()->whatsapp_read_at);
    }

    public function test_fonnte_state_zero_is_not_marked_as_delivered(): void
    {
        config(['services.fonnte.webhook_secret' => 'rahasia-uji']);
        $payment = $this->sentPayment('6281234567890', ['80367171']);

        $this->postJson('/fonnte/webhook/status?key=rahasia-uji', [
            'id' => 80367171,
            'status' => 'sent',
            'state' => '0',
        ])->assertOk();

        $this->assertSame('failed', $payment->fresh()->whatsapp_delivery_status);
    }

    public function test_reply_from_repeat_donor_marks_latest_message(): void
    {
        config(['services.fonnte.webhook_secret' => 'rahasia-uji']);
        $old = $this->sentPayment('6281234567890', ['1'], now()->subDay());
        $new = $this->sentPayment('6281234567890', ['2'], now());

        $this->postJson('/fonnte/webhook/incoming?key=rahasia-uji', ['sender' => '081234567890', 'message' => 'ok'])->assertOk()->assertJson(['matched' => true]);

        $this->assertSame('replied', $new->fresh()->whatsapp_delivery_status);
        $this->assertSame('sent', $old->fresh()->whatsapp_delivery_status);
    }

    public function test_incoming_reply_matches_phone_from_user_profile_and_uses_webhook_timestamp(): void
    {
        config(['services.fonnte.webhook_secret' => 'rahasia-uji']);
        $payment = $this->sentPayment('6281234567890', ['3']);
        $payment->donasi->forceFill(['no_hp' => null])->save();
        $payment->donasi->user->forceFill(['nomor' => '081234567890'])->save();
        $timestamp = now()->subMinutes(5)->timestamp;

        $this->postJson('/fonnte/webhook/incoming?key=rahasia-uji', [
            'sender' => '6281234567890',
            'message' => 'Terima kasih',
            'timestamp' => $timestamp,
        ])->assertOk()->assertJson(['matched' => true]);

        $this->assertSame('replied', $payment->fresh()->whatsapp_delivery_status);
        $this->assertEquals($timestamp, $payment->fresh()->whatsapp_replied_at->timestamp);
    }

    public function test_admin_donation_dashboard_shows_fonnte_webhook_timeline(): void
    {
        $campaign = $this->createCampaignWithDonations();
        $donation = Donasi::where('campaign_id', $campaign->id)->firstOrFail();
        $payment = $donation->pembayaran;
        $payment->forceFill([
            'whatsapp_message_ids' => ['message-123'],
            'whatsapp_delivery_status' => 'replied',
            'whatsapp_sent_at' => now()->subMinutes(10),
            'whatsapp_delivered_at' => now()->subMinutes(9),
            'whatsapp_read_at' => now()->subMinutes(8),
            'whatsapp_replied_at' => now()->subMinutes(7),
        ])->save();

        $this->actingAs($this->createAdminUser())
            ->get(route('admin.donasi.index'))
            ->assertOk()
            ->assertSee('Monitoring WhatsApp')
            ->assertSee('Terkirim:')
            ->assertSee('Diterima:')
            ->assertSee('Dibaca:')
            ->assertSee('Dibalas:');
    }

    public function test_sender_without_digits_matches_nothing(): void
    {
        config(['services.fonnte.webhook_secret' => 'rahasia-uji']);
        $payment = $this->sentPayment('6281234567890', ['1']);

        $this->postJson('/fonnte/webhook/incoming?key=rahasia-uji', ['sender' => 'abc'])->assertOk()->assertJson(['matched' => false]);

        $this->assertSame('sent', $payment->fresh()->whatsapp_delivery_status);
    }

    public function test_export_rows_stay_aligned_with_headers(): void
    {
        $this->createCampaignWithDonations();
        $content = $this->actingAs($this->createAdminUser())->get(route('admin.donasi.export'))->getContent();

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $content);
        $rows = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($path)->getActiveSheet()->toArray();
        unlink($path);

        foreach ($rows as $row) {
            $this->assertNotSame('', (string) end($row), 'Kolom terakhir (Status Pencairan) kosong: baris bergeser.');
        }
        $column = array_search('Status WhatsApp', $rows[0], true);
        $this->assertSame('Belum dikirim', $rows[1][$column]);
    }

    public function test_admin_can_mark_and_unmark_whatsapp_follow_up(): void
    {
        $this->createCampaignWithDonations();
        $admin = $this->createAdminUser();
        $donation = Donasi::firstOrFail();

        $this->actingAs($admin)->patch(route('admin.donasi.whatsapp.follow-up', $donation->id), ['followed_up' => 1])->assertSessionHas('success');
        $this->assertSame($admin->id, (int) $donation->pembayaran->fresh()->whatsapp_followed_up_by);

        $this->actingAs($admin)->patch(route('admin.donasi.whatsapp.follow-up', $donation->id), ['followed_up' => 0]);
        $this->assertNull($donation->pembayaran->fresh()->whatsapp_followed_up_at);
    }

    private function sentPayment(string $phone, array $ids, $sentAt = null): Pembayaran
    {
        if (!Donasi::exists()) {
            $this->createCampaignWithDonations();
        }
        // Setiap panggilan memakai donasi yang belum punya pesan WhatsApp.
        $donasi = Donasi::whereHas('pembayaran', fn ($q) => $q->whereNull('whatsapp_message_ids'))->orderBy('id')->firstOrFail();
        $donasi->forceFill(['no_hp' => $phone])->save();

        $payment = $donasi->pembayaran;
        $payment->forceFill(['whatsapp_message_ids' => $ids, 'whatsapp_delivery_status' => 'sent', 'whatsapp_sent_at' => $sentAt ?? now()])->save();

        return $payment;
    }

    public function test_fonnte_history_import_is_dry_run_idempotent_and_preserves_unknown_state(): void
    {
        $campaign = $this->createCampaignWithDonations();
        $payments = Pembayaran::whereHas('donasi', fn ($query) => $query->where('campaign_id', $campaign->id))->orderBy('id')->get();
        $payments[0]->forceFill(['whatsapp_message_ids' => ['203545876']])->save();
        $payments[1]->forceFill(['whatsapp_message_ids' => ['203944129']])->save();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['ID', 'Target', 'Message', 'Status', 'State', 'Delay', 'Requested', 'Type', 'Schedule', 'URL', 'Recurring'],
            [203545876, '6280000000000', 'redacted fixture', 'sent', '2', '0-0', '2026-12-29 21:41:40', 'text', '', '', 'No'],
            [203944129, '6280000000000', 'redacted fixture', 'sent', 'read', '0-0', '2026-12-31 15:25:04', 'text', '', '', 'No'],
            [999999999, '6280000000000', 'redacted fixture', 'sent', 'sent', '0-0', '2026-12-31 17:31:44', 'text', '', '', 'No'],
        ], null, 'A1');
        $path = tempnam(sys_get_temp_dir(), 'fonnte-history-') . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        try {
            $importer = app(FonnteHistoryImportService::class);
            $dryRun = $importer->import($path, false);
            $this->assertSame(3, $dryRun['rows']);
            $this->assertSame(2, $dryRun['matched']);
            $this->assertSame(2, $dryRun['updated']);
            $this->assertSame(1, $dryRun['unmatched']);
            $this->assertSame('not_sent', $payments[0]->fresh()->whatsapp_delivery_status);
            $this->assertNull($payments[0]->fresh()->whatsapp_sent_at);

            $applied = $importer->import($path, true);
            $this->assertSame(2, $applied['updated']);
            $this->assertSame('sent', $payments[0]->fresh()->whatsapp_delivery_status);
            $this->assertSame('2', $payments[0]->fresh()->whatsapp_delivery_state);
            $this->assertNotNull($payments[0]->fresh()->whatsapp_sent_at);
            $this->assertSame('read', $payments[1]->fresh()->whatsapp_delivery_status);
            $this->assertNull($payments[1]->fresh()->whatsapp_read_at);

            $again = $importer->import($path, true);
            $this->assertSame(2, $again['unchanged']);
            $this->assertSame(0, $again['updated']);
        } finally {
            @unlink($path);
        }
    }

    public function test_fonnte_history_import_handles_failed_replied_and_ambiguous_ids(): void
    {
        $firstCampaign = $this->createCampaignWithDonations();
        $secondCampaign = $this->createCampaignWithDonations();
        $payments = Pembayaran::whereHas('donasi', fn ($query) => $query->whereIn('campaign_id', [$firstCampaign->id, $secondCampaign->id]))->orderBy('id')->get();

        $payments[0]->forceFill(['whatsapp_message_ids' => ['203545876'], 'whatsapp_delivery_status' => 'sent'])->save();
        $payments[1]->forceFill(['whatsapp_message_ids' => ['203944129'], 'whatsapp_delivery_status' => 'sent'])->save();
        $payments[2]->forceFill(['whatsapp_message_ids' => ['203552139'], 'whatsapp_delivery_status' => 'replied'])->save();
        $payments[3]->forceFill(['whatsapp_message_ids' => ['203545876'], 'whatsapp_delivery_status' => 'sent'])->save();

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray([
            ['ID', 'Status', 'State', 'Requested'],
            [203545876, 'failed', 'failed', '2026-12-29 21:41:40'],
            [203944129, 'failed', 'failed', '2026-12-31 15:25:04'],
            [203552139, 'sent', 'sent', '2026-12-29 22:06:04'],
        ], null, 'A1');
        $path = tempnam(sys_get_temp_dir(), 'fonnte-history-edge-') . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        try {
            $result = app(FonnteHistoryImportService::class)->import($path, true);
            $this->assertSame(3, $result['rows']);
            $this->assertSame(1, $result['ambiguous']);
            $this->assertSame(1, $result['updated']);
            $this->assertSame('failed', $payments[1]->fresh()->whatsapp_delivery_status);
            $this->assertSame('replied', $payments[2]->fresh()->whatsapp_delivery_status);
            $this->assertSame('sent', $payments[0]->fresh()->whatsapp_delivery_status);
            $this->assertSame('sent', $payments[3]->fresh()->whatsapp_delivery_status);
        } finally {
            @unlink($path);
        }
    }

namespace Tests\Feature;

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
use App\Services\FonnteHistoryImportService;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AdminDonasiTest extends TestCase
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

    public function test_admin_can_view_donasi_index_with_pagination(): void
    {
        $admin = $this->createAdminUser();
        $this->createCampaignWithDonations();

        $response = $this->actingAs($admin)->get(route('admin.donasi.index'));

        $response->assertStatus(200);
        $response->assertViewIs('admin.donasi.index');
        $response->assertViewHas('donasi');
        $response->assertViewHas('totalDonasiCount', 2);
        $response->assertViewHas('totalTerkumpul', 50000);
        $response->assertViewHas('settlementCount', 1);
        $response->assertViewHas('pendingCount', 1);
        $response->assertSee('Ahmad Donatur');
        $response->assertSee('Budi Santoso');
    }

    public function test_admin_can_export_donasi_to_xlsx(): void
    {
        $admin = $this->createAdminUser();
        $this->createCampaignWithDonations();

        $response = $this->actingAs($admin)->get(route('admin.donasi.export'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('.xlsx', $response->headers->get('Content-Disposition'));

        $content = $response->getContent();
        $this->assertSame("PK\x03\x04", substr($content, 0, 4));
        $this->assertStringContainsString('ID Donasi', $content);
        $this->assertStringContainsString('Order ID', $content);
        $this->assertStringContainsString('Ahmad Donatur', $content);
        $this->assertStringContainsString('Budi Santoso', $content);
        $this->assertStringContainsString('Settlement', $content);
        $this->assertStringContainsString('Pending', $content);
    }

    public function test_admin_can_export_donasi_with_filter(): void
    {
        $admin = $this->createAdminUser();
        $this->createCampaignWithDonations();

        $response = $this->actingAs($admin)->get(route('admin.donasi.export', ['status' => 'settlement']));

        $response->assertStatus(200);

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $this->assertStringContainsString('Ahmad Donatur', $content);
        $this->assertStringNotContainsString('Budi Santoso', $content);
    }
    public function test_xlsx_export_keeps_untrusted_values_as_text_cells(): void
    {
        $admin = $this->createAdminUser();
        $campaign = $this->createCampaignWithDonations();
        $donation = Donasi::where('campaign_id', $campaign->id)->firstOrFail();

        $campaign->update([
            'judul' => '=HYPERLINK("https://example.test","campaign")',
        ]);
        $donation->update([
            'nama_donatur' => '=1+1',
            'email' => '+cmd@example.test',
            'pesan_doa' => '@SUM(1,1)',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.donasi.export'));
        $response->assertOk();

        $content = $response->getContent();
        $this->assertStringContainsString('t="inlineStr"', $content);
        $this->assertStringContainsString('=HYPERLINK', $content);
        $this->assertStringContainsString('=1+1', $content);
        $this->assertStringContainsString('+cmd@example.test', $content);
        $this->assertStringContainsString('@SUM(1,1)', $content);
        $this->assertStringNotContainsString('<f>', $content);
    }

    public function test_admin_can_filter_donations_by_payment_channel(): void
    {
        $admin = $this->createAdminUser();
        $campaign = $this->createCampaignWithDonations();
        $channels = PaymentChannel::orderBy('id')->take(2)->get();

        $this->assertCount(2, $channels);
        $pendingDonation = Donasi::where('campaign_id', $campaign->id)
            ->where('nama_donatur', 'Budi Santoso')
            ->firstOrFail();
        $pendingDonation->pembayaran()->update([
            'payment_channel_id' => $channels[1]->id,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.donasi.index', [
            'payment_channel_id' => $channels[1]->id,
        ]));

        $response->assertOk();
        $response->assertSee('Budi Santoso');
        $response->assertDontSee('Ahmad Donatur');
        $response->assertViewHas('totalDonasiCount', 1);
    }

    public function test_xlsx_export_respects_payment_channel_filter(): void
    {
        $admin = $this->createAdminUser();
        $campaign = $this->createCampaignWithDonations();
        $channels = PaymentChannel::orderBy('id')->take(2)->get();

        $this->assertCount(2, $channels);
        $pendingDonation = Donasi::where('campaign_id', $campaign->id)
            ->where('nama_donatur', 'Budi Santoso')
            ->firstOrFail();
        $pendingDonation->pembayaran()->update([
            'payment_channel_id' => $channels[1]->id,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.donasi.export', [
            'payment_channel_id' => $channels[1]->id,
        ]));

        $response->assertOk();
        $content = $response->getContent();
        $this->assertStringContainsString('Budi Santoso', $content);
        $this->assertStringNotContainsString('Ahmad Donatur', $content);
    }

    public function test_webhooks_reject_missing_or_wrong_secret(): void
    {
        config(['services.fonnte.webhook_secret' => 'rahasia-uji']);
        foreach (['status', 'incoming'] as $hook) {
            $this->postJson("/fonnte/webhook/$hook", ['id' => 1, 'sender' => '6281234567890'])->assertUnauthorized();
            $this->postJson("/fonnte/webhook/$hook?key=salah", ['id' => 1, 'sender' => '6281234567890'])->assertUnauthorized();
        }
    }

    public function test_webhook_routes_skip_csrf_verification(): void
    {
        foreach (['status', 'incoming'] as $hook) {
            $route = app('router')->getRoutes()->getByName("fonnte.webhook.$hook");
            $middleware = app('router')->gatherRouteMiddleware($route);
            $this->assertEmpty(array_filter($middleware, fn ($m) => is_string($m) && (str_contains($m, 'Csrf') || str_contains($m, 'Forgery'))));
        }
    }

    public function test_numeric_id_then_stateid_only_update_is_recorded(): void
    {
        config(['services.fonnte.webhook_secret' => 'rahasia-uji']);
        $payment = $this->sentPayment('6281234567890', ['80367170']);

        $this->postJson('/fonnte/webhook/status?key=rahasia-uji', ['id' => 80367170, 'stateid' => 'abc', 'status' => 'sent', 'state' => 'delivered'])->assertOk();
        $this->postJson('/fonnte/webhook/status?key=rahasia-uji', ['stateid' => 'abc', 'state' => 'read'])->assertOk();

        $this->assertSame('read', $payment->fresh()->whatsapp_delivery_status);
        $this->assertNotNull($payment->fresh()->whatsapp_read_at);
    }

    public function test_fonnte_state_zero_is_not_marked_as_delivered(): void
    {
        config(['services.fonnte.webhook_secret' => 'rahasia-uji']);
        $payment = $this->sentPayment('6281234567890', ['80367171']);

        $this->postJson('/fonnte/webhook/status?key=rahasia-uji', [
            'id' => 80367171,
            'status' => 'sent',
            'state' => '0',
        ])->assertOk();

        $this->assertSame('failed', $payment->fresh()->whatsapp_delivery_status);
    }

    public function test_reply_from_repeat_donor_marks_latest_message(): void
    {
        config(['services.fonnte.webhook_secret' => 'rahasia-uji']);
        $old = $this->sentPayment('6281234567890', ['1'], now()->subDay());
        $new = $this->sentPayment('6281234567890', ['2'], now());

        $this->postJson('/fonnte/webhook/incoming?key=rahasia-uji', ['sender' => '081234567890', 'message' => 'ok'])->assertOk()->assertJson(['matched' => true]);

        $this->assertSame('replied', $new->fresh()->whatsapp_delivery_status);
        $this->assertSame('sent', $old->fresh()->whatsapp_delivery_status);
    }

    public function test_incoming_reply_matches_phone_from_user_profile_and_uses_webhook_timestamp(): void
    {
        config(['services.fonnte.webhook_secret' => 'rahasia-uji']);
        $payment = $this->sentPayment('6281234567890', ['3']);
        $payment->donasi->forceFill(['no_hp' => null])->save();
        $payment->donasi->user->forceFill(['nomor' => '081234567890'])->save();
        $timestamp = now()->subMinutes(5)->timestamp;

        $this->postJson('/fonnte/webhook/incoming?key=rahasia-uji', [
            'sender' => '6281234567890',
            'message' => 'Terima kasih',
            'timestamp' => $timestamp,
        ])->assertOk()->assertJson(['matched' => true]);

        $this->assertSame('replied', $payment->fresh()->whatsapp_delivery_status);
        $this->assertEquals($timestamp, $payment->fresh()->whatsapp_replied_at->timestamp);
    }

    public function test_admin_donation_dashboard_shows_fonnte_webhook_timeline(): void
    {
        $campaign = $this->createCampaignWithDonations();
        $donation = Donasi::where('campaign_id', $campaign->id)->firstOrFail();
        $payment = $donation->pembayaran;
        $payment->forceFill([
            'whatsapp_message_ids' => ['message-123'],
            'whatsapp_delivery_status' => 'replied',
            'whatsapp_sent_at' => now()->subMinutes(10),
            'whatsapp_delivered_at' => now()->subMinutes(9),
            'whatsapp_read_at' => now()->subMinutes(8),
            'whatsapp_replied_at' => now()->subMinutes(7),
        ])->save();

        $this->actingAs($this->createAdminUser())
            ->get(route('admin.donasi.index'))
            ->assertOk()
            ->assertSee('Monitoring WhatsApp')
            ->assertSee('Terkirim:')
            ->assertSee('Diterima:')
            ->assertSee('Dibaca:')
            ->assertSee('Dibalas:');
    }

    public function test_sender_without_digits_matches_nothing(): void
    {
        config(['services.fonnte.webhook_secret' => 'rahasia-uji']);
        $payment = $this->sentPayment('6281234567890', ['1']);

        $this->postJson('/fonnte/webhook/incoming?key=rahasia-uji', ['sender' => 'abc'])->assertOk()->assertJson(['matched' => false]);

        $this->assertSame('sent', $payment->fresh()->whatsapp_delivery_status);
    }

    public function test_export_rows_stay_aligned_with_headers(): void
    {
        $this->createCampaignWithDonations();
        $content = $this->actingAs($this->createAdminUser())->get(route('admin.donasi.export'))->getContent();

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $content);
        $rows = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($path)->getActiveSheet()->toArray();
        unlink($path);

        foreach ($rows as $row) {
            $this->assertNotSame('', (string) end($row), 'Kolom terakhir (Status Pencairan) kosong: baris bergeser.');
        }
        $column = array_search('Status WhatsApp', $rows[0], true);
        $this->assertSame('Belum dikirim', $rows[1][$column]);
    }

    public function test_admin_can_mark_and_unmark_whatsapp_follow_up(): void
    {
        $this->createCampaignWithDonations();
        $admin = $this->createAdminUser();
        $donation = Donasi::firstOrFail();

        $this->actingAs($admin)->patch(route('admin.donasi.whatsapp.follow-up', $donation->id), ['followed_up' => 1])->assertSessionHas('success');
        $this->assertSame($admin->id, (int) $donation->pembayaran->fresh()->whatsapp_followed_up_by);

        $this->actingAs($admin)->patch(route('admin.donasi.whatsapp.follow-up', $donation->id), ['followed_up' => 0]);
        $this->assertNull($donation->pembayaran->fresh()->whatsapp_followed_up_at);
    }

    private function sentPayment(string $phone, array $ids, $sentAt = null): Pembayaran
    {
        if (!Donasi::exists()) {
            $this->createCampaignWithDonations();
        }
        // Setiap panggilan memakai donasi yang belum punya pesan WhatsApp.
        $donasi = Donasi::whereHas('pembayaran', fn ($q) => $q->whereNull('whatsapp_message_ids'))->orderBy('id')->firstOrFail();
        $donasi->forceFill(['no_hp' => $phone])->save();

        $payment = $donasi->pembayaran;
        $payment->forceFill(['whatsapp_message_ids' => $ids, 'whatsapp_delivery_status' => 'sent', 'whatsapp_sent_at' => $sentAt ?? now()])->save();

        return $payment;
    }

    public function test_fonnte_history_import_is_dry_run_idempotent_and_preserves_unknown_state(): void
    {
        $campaign = $this->createCampaignWithDonations();
        $payments = Pembayaran::whereHas('donasi', fn ($query) => $query->where('campaign_id', $campaign->id))->orderBy('id')->get();
        $payments[0]->forceFill(['whatsapp_message_ids' => ['203545876']])->save();
        $payments[1]->forceFill(['whatsapp_message_ids' => ['203944129']])->save();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['ID', 'Target', 'Message', 'Status', 'State', 'Delay', 'Requested', 'Type', 'Schedule', 'URL', 'Recurring'],
            [203545876, '6280000000000', 'redacted fixture', 'sent', '2', '0-0', '2026-12-29 21:41:40', 'text', '', '', 'No'],
            [203944129, '6280000000000', 'redacted fixture', 'sent', 'read', '0-0', '2026-12-31 15:25:04', 'text', '', '', 'No'],
            [999999999, '6280000000000', 'redacted fixture', 'sent', 'sent', '0-0', '2026-12-31 17:31:44', 'text', '', '', 'No'],
        ], null, 'A1');
        $path = tempnam(sys_get_temp_dir(), 'fonnte-history-') . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        try {
            $importer = app(FonnteHistoryImportService::class);
            $dryRun = $importer->import($path, false);
            $this->assertSame(3, $dryRun['rows']);
            $this->assertSame(2, $dryRun['matched']);
            $this->assertSame(2, $dryRun['updated']);
            $this->assertSame(1, $dryRun['unmatched']);
            $this->assertSame('not_sent', $payments[0]->fresh()->whatsapp_delivery_status);
            $this->assertNull($payments[0]->fresh()->whatsapp_sent_at);

            $applied = $importer->import($path, true);
            $this->assertSame(2, $applied['updated']);
            $this->assertSame('sent', $payments[0]->fresh()->whatsapp_delivery_status);
            $this->assertSame('2', $payments[0]->fresh()->whatsapp_delivery_state);
            $this->assertNotNull($payments[0]->fresh()->whatsapp_sent_at);
            $this->assertSame('read', $payments[1]->fresh()->whatsapp_delivery_status);
            $this->assertNull($payments[1]->fresh()->whatsapp_read_at);

            $again = $importer->import($path, true);
            $this->assertSame(2, $again['unchanged']);
            $this->assertSame(0, $again['updated']);
        } finally {
            @unlink($path);
        }
    }

    public function test_fonnte_history_import_handles_failed_replied_and_ambiguous_ids(): void
    {
        $campaign = $this->createCampaignWithDonations();
        $payments = Pembayaran::whereHas('donasi', fn ($query) => $query->where('campaign_id', $campaign->id))->orderBy('id')->get();
        $payments[0]->forceFill([
            'whatsapp_message_ids' => ['203545876'],
            'whatsapp_delivery_status' => 'sent',
        ])->save();
        $payments[1]->forceFill([
            'whatsapp_message_ids' => ['203944129', '203545876'],
            'whatsapp_delivery_status' => 'replied',
        ])->save();

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray([
            ['ID', 'Status', 'State', 'Requested'],
            [203545876, 'failed', 'failed', '2026-12-29 21:41:40'],
            [203944129, 'sent', 'sent', '2026-12-31 15:25:04'],
        ], null, 'A1');
        $path = tempnam(sys_get_temp_dir(), 'fonnte-history-edge-') . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        try {
            $result = app(FonnteHistoryImportService::class)->import($path, true);
            $this->assertSame(2, $result['rows']);
            $this->assertSame(1, $result['ambiguous']);
            $this->assertSame(1, $result['updated']);
            $this->assertSame('sent', $payments[0]->fresh()->whatsapp_delivery_status);
            $this->assertSame('replied', $payments[1]->fresh()->whatsapp_delivery_status);
        } finally {
            @unlink($path);
        }
    }

}
