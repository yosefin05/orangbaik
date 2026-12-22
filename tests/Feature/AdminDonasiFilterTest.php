<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Donasi;
use App\Models\Kategori;
use App\Models\Penggalang_Dana;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDonasiFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\KategoriSeeder::class);
        $this->seed(\Database\Seeders\PaymentGatewaySeeder::class);
        $this->seed(\Database\Seeders\PaymentChannelSeeder::class);
        $this->admin = User::factory()->create(['role' => 'admin']);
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

    private function donation(Campaign $campaign, string $name, string $status, string $date): Donasi
    {
        $donasi = Donasi::create(['campaign_id' => $campaign->id, 'nama_donatur' => $name, 'nominal' => 10000]);
        $donasi->forceFill(['created_at' => $date])->save();
        $donasi->pembayaran()->create(['order_id' => 'T-' . $donasi->id, 'transaction_status' => $status, 'payment_type' => 'manual']);

        return $donasi;
    }

    private function names(string $query): array
    {
        $response = $this->actingAs($this->admin)->get('/admin/donasi?' . $query)->assertOk();

        return $response->viewData('donasi')->pluck('nama_donatur')->sort()->values()->all();
    }

    public function test_filters_combine_and_reset(): void
    {
        $a = $this->campaign();
        $b = $this->campaign();
        $this->donation($a, 'Ani', 'settlement', '2026-12-01 10:00:00');
        $this->donation($a, 'Budi', 'pending', '2026-12-05 10:00:00');
        $this->donation($b, 'Citra', 'expire', '2026-12-10 10:00:00');

        $this->assertSame(['Ani', 'Budi'], $this->names('campaign_id=' . $a->id));
        $this->assertSame(['Ani'], $this->names('campaign_id=' . $a->id . '&status=settlement&search=an'));
        $this->assertSame(['Citra'], $this->names('status=expired'));
        $this->assertSame(['Budi'], $this->names('date_from=2026-12-02&date_to=2026-12-06'));
        $this->assertSame([], $this->names('search=tidakada'));
        $this->assertSame(['Ani', 'Budi', 'Citra'], $this->names(''));
        $this->assertSame(['Ani', 'Budi', 'Citra'], $this->names('search[]=x&status[]=y'));
        $this->get('/admin/donasi?search=tidakada')->assertSee('Tidak ada donasi yang cocok');
    }

    public function test_pagination_and_detail_keep_filter_context(): void
    {
        $campaign = $this->campaign();
        foreach (range(1, 21) as $i) {
            $last = $this->donation($campaign, 'Donatur ' . $i, 'pending', '2026-12-01 10:00:00');
        }

        $page = $this->actingAs($this->admin)->get('/admin/donasi?status=pending&page=2')->assertOk();
        $this->assertCount(1, $page->viewData('donasi'));
        $context = '/admin/donasi?page=2&status=pending';
        $page->assertSee('return_to=' . urlencode('/admin/donasi?status=pending&page=2'), false);

        $this->get('/admin/donasi/' . $last->id . '?' . http_build_query(['return_to' => $context]))
            ->assertOk()
            ->assertSee('href="' . e(url($context)) . '"', false);

        $this->get('/admin/donasi/' . $last->id . '?return_to=https://evil.example/admin/donasi')
            ->assertOk()
            ->assertDontSee('href="https://evil.example', false);
    }
}
