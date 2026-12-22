<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ReturnUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class AdminReturnContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_sanitize_accepts_only_internal_admin_paths(): void
    {
        $req = Request::create('http://localhost/admin/users');
        $ok = ['/admin/users?search=ani&page=3', '/admin/donasi?status=pending&sort=asc', 'http://localhost/admin/users?page=2'];
        foreach ($ok as $v) {
            $this->assertNotNull(ReturnUrl::sanitize($v, $req), $v);
        }
        $this->assertSame('/admin/users?page=2', ReturnUrl::sanitize('http://localhost/admin/users?page=2', $req));

        $bad = [
            'https://evil.example/admin/users', '//evil.example/admin', '/\\evil.example', 'javascript:alert(1)',
            '/', '/login', '/admin/../etc/passwd', '/adminx/users', "/admin/users\r\nSet-Cookie: x=1",
            'http://user:pass@localhost/admin/users', '', null, ['a'], str_repeat('/admin/', 400),
        ];
        foreach ($bad as $v) {
            $this->assertNull(ReturnUrl::sanitize($v, $req), is_string($v) ? $v : gettype($v));
        }
    }

    public function test_update_returns_to_filtered_listing(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create(['role' => 'user']);

        $res = $this->actingAs($admin)->put(route('admin.users.update', $target), [
            'name' => 'Nama Baru', 'email' => $target->email, 'role' => 'user',
            'return_to' => '/admin/users?search=baru&page=2',
        ]);
        $res->assertRedirect(url('/admin/users?search=baru&page=2'));
    }

    public function test_malicious_return_to_falls_back_to_index(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create(['role' => 'user']);

        $res = $this->actingAs($admin)->put(route('admin.users.update', $target), [
            'name' => 'X', 'email' => $target->email, 'role' => 'user', 'return_to' => 'https://evil.example/phish',
        ]);
        $res->assertRedirect(route('admin.users.index'));
    }

    public function test_listing_page_embeds_current_filters_in_action_forms(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['role' => 'user', 'name' => 'Cari Saya']);

        $this->actingAs($admin)->get('/admin/users?search=Cari')->assertOk()
            ->assertSee('name="return_to"', false);
    }

    public function test_users_create_route_no_longer_500s(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/admin/users/create')->assertStatus(405);  // /users/{user} hanya mengizinkan PUT/PATCH/DELETE; yang penting bukan 500
    }

    public function test_berita_update_returns_to_the_listing_it_was_opened_from(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $berita = \App\Models\Berita::create(['user_id' => $admin->id, 'judul' => 'Kabar', 'slug' => 'kabar', 'isi' => '<p>Isi</p>', 'thumbnail' => 'berita/a.jpg', 'status' => 'published']);

        $this->actingAs($admin)->put(route('admin.berita.update', $berita), [
            'judul' => 'Kabar Baru', 'isi' => '<p>Isi</p>', 'return_to' => '/admin/berita?page=2',
        ])->assertRedirect(url('/admin/berita?page=2'));
    }
}
