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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class KonfirmasiBuktiTransferTest extends TestCase
{
    use RefreshDatabase;

    protected User $userA;
    protected User $userB;
    protected User $admin;
    protected Campaign $campaign;
    protected PaymentGateway $gatewayManual;
    protected PaymentGateway $gatewayMidtrans;
    protected PaymentGateway $gatewayFlip;
    protected PaymentChannel $channelManual;
    protected PaymentChannel $channelMidtrans;
    protected PaymentChannel $channelFlip;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('private');

        Config::set('midtrans.serverKey', 'SB-Mid-server-TESTKEY12345');
        Config::set('midtrans.clientKey', 'SB-Mid-client-TESTKEY12345');
        Config::set('payment.flip.webhook_token', 'FLIP_SECRET_TOKEN_123');

        $this->userA = User::factory()->create(['role' => 'user']);
        $this->userB = User::factory()->create(['role' => 'user']);
        $this->admin = User::factory()->create(['role' => 'admin']);

        $penggalang = Penggalang_Dana::create([
            'user_id'          => $this->userA->id,
            'verified_by'      => $this->admin->id,
            'jenis_penggalang' => 'organisasi',
            'foto_profil'      => 'profil.jpg',
            'nama_penggalang'  => 'Yayasan OrangBaik',
            'email'            => 'yayasan@orangbaik.id',
            'no_telepon'       => '08123456789',
            'alamat'           => 'Jakarta',
            'status'           => 'approved',
        ]);

        $kategori = Kategori::create([
            'nama_kategori' => 'Kemanusiaan',
            'slug'          => 'kemanusiaan',
        ]);

        $this->campaign = Campaign::create([
            'penggalang_dana_id' => $penggalang->id,
            'kategori_id'        => $kategori->id,
            'thumbnail'          => 'thumb.jpg',
            'judul'              => 'Bantu Pendidikan Yatim',
            'slug'               => 'bantu-pendidikan-yatim',
            'deskripsi'          => 'Deskripsi campaign bantuan',
            'tanggal_mulai'      => now()->subDay(),
            'tanggal_berakhir'   => now()->addDays(30),
            'target_donasi'      => 10000000,
            'minimal_donasi'     => 10000,
            'is_active'          => true,
            'campaign_type'      => 'regular',
            'approval_status'    => 'approved',
        ]);

        $this->gatewayManual = PaymentGateway::create([
            'name'      => 'Manual Transfer',
            'code'      => 'manual',
            'driver'    => 'manual',
            'is_active' => true,
        ]);

        $this->channelManual = PaymentChannel::create([
            'payment_gateway_id' => $this->gatewayManual->id,
            'name'               => 'BCA Manual',
            'channel_code'       => 'bca_manual',
            'account_name'       => 'Yayasan OrangBaik',
            'account_number'     => '1234567890',
            'payment_type'       => 'transfer',
            'sort_order'         => 1,
            'is_active'          => true,
        ]);

        $this->gatewayMidtrans = PaymentGateway::create([
            'name'      => 'Midtrans',
            'code'      => 'midtrans',
            'driver'    => 'midtrans',
            'is_active' => true,
        ]);

        $this->channelMidtrans = PaymentChannel::create([
            'payment_gateway_id' => $this->gatewayMidtrans->id,
            'name'               => 'GoPay / QRIS',
            'channel_code'       => 'gopay',
            'payment_type'       => 'instant',
            'sort_order'         => 2,
            'is_active'          => true,
        ]);

        $this->gatewayFlip = PaymentGateway::create([
            'name'      => 'Flip',
            'code'      => 'flip',
            'driver'    => 'flip',
            'is_active' => true,
        ]);

        $this->channelFlip = PaymentChannel::create([
            'payment_gateway_id' => $this->gatewayFlip->id,
            'name'               => 'BNI Virtual Account (Flip)',
            'channel_code'       => 'bni',
            'payment_type'       => 'va',
            'sort_order'         => 3,
            'is_active'          => true,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | 1. GUEST PAYMENT IDOR TESTS
    |--------------------------------------------------------------------------
    */

    private function payment(?int $userId): Pembayaran
    {
        $donasi = Donasi::create([
            'campaign_id' => $this->campaign->id, 'user_id' => $userId,
            'nama_donatur' => 'Donatur', 'no_hp' => '081299990006', 'nominal' => 75000,
        ]);

        return Pembayaran::create([
            'donasi_id' => $donasi->id, 'payment_channel_id' => $this->channelManual->id,
            'payment_token' => (string) Str::uuid(), 'order_id' => 'OB-KONF-' . $donasi->id,
            'transaction_status' => 'pending', 'payment_type' => 'transfer',
        ]);
    }

    private function upload(Pembayaran $p, array $query = [], ?UploadedFile $file = null)
    {
        return $this->post(route('donasi.bayar.upload_bukti', ['pembayaran' => $p->id] + $query), [
            'bukti_transfer' => $file ?? UploadedFile::fake()->image('bukti.jpg'),
        ]);
    }

    public function test_guest_is_redirected_and_refresh_changes_nothing(): void
    {
        $p = $this->payment(null);
        $url = route('donasi.bayar.konfirmasi', ['pembayaran' => $p->id, 'token' => $p->payment_token]);

        $this->upload($p, ['token' => $p->payment_token])->assertRedirect($url);
        $before = $p->fresh()->only(['bukti_transfer', 'transaction_status', 'updated_at']);
        $counts = [Donasi::count(), Pembayaran::count()];
        $files = Storage::disk('private')->allFiles();

        foreach ([1, 2] as $visit) {
            $this->get($url)->assertOk()
                ->assertSee('Bukti Transfer Berhasil Dikirim!')
                ->assertSee($p->order_id)->assertSee('Bantu Pendidikan Yatim')->assertSee('Rp 75.000')
                ->assertSee('MENUNGGU VERIFIKASI')->assertSee('belum dinyatakan berhasil')
                ->assertDontSee($p->fresh()->bukti_transfer);
        }

        $this->assertEquals($before, $p->fresh()->only(['bukti_transfer', 'transaction_status', 'updated_at']));
        $this->assertSame('pending', $p->fresh()->transaction_status);
        $this->assertSame($counts, [Donasi::count(), Pembayaran::count()]);
        $this->assertSame($files, Storage::disk('private')->allFiles());
    }

    public function test_owner_is_redirected_without_token_and_others_are_blocked(): void
    {
        $p = $this->payment($this->userA->id);
        $url = route('donasi.bayar.konfirmasi', $p->id);

        $this->actingAs($this->userA);
        $this->upload($p)->assertRedirect($url);
        $this->get($url)->assertOk();

        $this->actingAs($this->userB)->get($url)->assertForbidden();
        auth()->logout();
        $this->get($url)->assertForbidden();
        $this->get($url . '?token=' . $p->payment_token)->assertForbidden();
    }

    public function test_guest_needs_the_matching_token(): void
    {
        $p = $this->payment(null);
        $other = $this->payment(null);
        $this->upload($p, ['token' => $p->payment_token]);

        $this->get(route('donasi.bayar.konfirmasi', $p->id))->assertForbidden();
        $this->get(route('donasi.bayar.konfirmasi', ['pembayaran' => $p->id, 'token' => $other->payment_token]))->assertForbidden();
    }

    public function test_failed_upload_never_reaches_confirmation(): void
    {
        $p = $this->payment(null);
        $instruksi = route('donasi.bayar.instruksi', ['pembayaran' => $p->id, 'token' => $p->payment_token]);

        $this->from($instruksi)
            ->upload($p, ['token' => $p->payment_token], UploadedFile::fake()->create('virus.exe', 5))
            ->assertRedirect($instruksi)->assertSessionHasErrors('bukti_transfer');
        $this->assertNull($p->fresh()->bukti_transfer);

        $this->get(route('donasi.bayar.konfirmasi', ['pembayaran' => $p->id, 'token' => $p->payment_token]))
            ->assertRedirect($instruksi);
    }

    public function test_empty_file_is_rejected_and_whatsapp_fallback_is_offered(): void
    {
        $p = $this->payment(null);
        $instruksi = route('donasi.bayar.instruksi', ['pembayaran' => $p->id, 'token' => $p->payment_token]);

        $this->from($instruksi)
            ->upload($p, ['token' => $p->payment_token], UploadedFile::fake()->create('bukti.jpg', 0))
            ->assertRedirect($instruksi)->assertSessionHasErrors('bukti_transfer');
        $this->assertNull($p->fresh()->bukti_transfer);

        $this->get($instruksi)->assertOk()
            ->assertSee('Kirim lewat WhatsApp admin')
            ->assertSee('https://wa.me/628998031318?text=', false)
            ->assertSee(rawurlencode($p->order_id), false);
    }

    public function test_confirmation_gives_way_once_payment_is_no_longer_pending(): void
    {
        $p = $this->payment(null);
        $this->upload($p, ['token' => $p->payment_token]);
        $params = ['pembayaran' => $p->id, 'token' => $p->payment_token];

        foreach (['settlement', 'failed'] as $status) {
            $p->update(['transaction_status' => $status]);
            $this->get(route('donasi.bayar.konfirmasi', $params))
                ->assertRedirect(route('donasi.bayar.instruksi', $params));
        }
    }
}
