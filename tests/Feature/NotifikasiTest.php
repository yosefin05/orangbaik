<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotifikasiTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_shows_flash_messages(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']))
            ->withSession(['warning' => 'Pengajuan Anda sudah tercatat.'])
            ->get(route('profile.user'))
            ->assertOk()
            ->assertSee('ob-flash-item is-warning', false)
            ->assertSee('Pengajuan Anda sudah tercatat.');
    }

    public function test_admin_error_is_shown_once_as_a_persistent_toast(): void
    {
        $html = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->withSession(['error' => 'Gagal menyimpan data uji.'])
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('data-persist', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, 'Gagal menyimpan data uji.'));
    }
}
