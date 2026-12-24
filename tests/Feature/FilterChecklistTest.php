<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FilterChecklistTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_halaman_filter_admin_menerima_pilihan_tunggal_maupun_banyak(): void
    {
        $this->actingAs($this->admin());

        foreach ([
            ['admin.donasi.index', ['status' => 'failed']],
            ['admin.donasi.index', ['status' => ['failed', 'expired'], 'campaign_id' => [1, 2], 'payment_channel_id' => [1]]],
            ['admin.penggalang_dana.index', ['status' => ['pending', 'approved'], 'jenis_penggalang' => ['individu']]],
            ['admin.campaign.index', ['status' => ['active', 'pending', 'expired', 'rejected', 'upcoming', 'inactive'], 'type' => ['regular', 'emergency']]],
            ['admin.fundraiser.index', ['status' => ['active', 'inactive'], 'campaign_id' => [1]]],
        ] as [$route, $query]) {
            $this->get(route($route, $query))->assertOk()->assertSee('ob-check', false);
        }
    }

    public function test_aksi_dari_live_js_menerima_tujuan_redirect_sebagai_json(): void
    {
        $this->actingAs($this->admin())
            ->post(route('logout'), [], ['X-Live' => '1'])
            ->assertOk()
            ->assertJsonStructure(['redirect']);
    }

    public function test_submit_biasa_tetap_redirect(): void
    {
        $this->actingAs($this->admin())->post(route('logout'))->assertRedirect();
    }
}
