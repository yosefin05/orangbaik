<?php

namespace Tests\Feature;

use App\Models\Berita;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminBeritaCrudTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_publishing_without_thumbnail_returns_field_validation_instead_of_server_error(): void
    {
        $this->actingAs($this->admin())
            ->from(route('admin.berita.create'))
            ->post(route('admin.berita.store'), [
                'action' => 'publish',
                'judul' => 'Berita tanpa thumbnail',
                'isi' => '<p>Isi berita.</p>',
            ])
            ->assertRedirect(route('admin.berita.create'))
            ->assertSessionHasErrors('thumbnail');

        $this->assertDatabaseCount('berita', 0);
    }

    public function test_admin_can_save_a_draft_without_thumbnail(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.berita.store'), [
                'action' => 'draft',
                'judul' => 'Draft tanpa thumbnail',
                'isi' => '',
            ])
            ->assertRedirect(route('admin.berita.index'));

        $this->assertDatabaseHas('berita', [
            'judul' => 'Draft tanpa thumbnail',
            'thumbnail' => null,
            'status' => 'draft',
        ]);
    }

    public function test_duplicate_titles_receive_unique_slugs_instead_of_http_500(): void
    {
        $admin = $this->admin();

        $payload = [
            'action' => 'publish',
            'judul' => 'Kabar OrangBaik',
            'isi' => '<p>Isi berita.</p>',
            'thumbnail' => UploadedFile::fake()->image('thumbnail.jpg'),
        ];

        Storage::fake('public');

        $this->actingAs($admin)
            ->post(route('admin.berita.store'), $payload)
            ->assertRedirect(route('admin.berita.index'));

        $this->actingAs($admin)
            ->post(route('admin.berita.store'), $payload)
            ->assertRedirect(route('admin.berita.index'));

        $this->assertDatabaseHas('berita', ['slug' => 'kabar-orangbaik']);
        $this->assertDatabaseHas('berita', ['slug' => 'kabar-orangbaik-2']);
    }

    public function test_embedded_base64_image_is_saved_and_rewritten_to_storage_url(): void
    {
        $admin = $this->admin();
        Storage::fake('public');

        $image = UploadedFile::fake()->image('inline.png', 12, 12);
        $base64 = base64_encode(file_get_contents($image->getRealPath()));

        $this->actingAs($admin)
            ->post(route('admin.berita.store'), [
                'action' => 'publish',
                'judul' => 'Berita dengan gambar konten',
                'isi' => '<p>Isi berita.</p><img src="data:image/png;base64,' . $base64 . '">' . '<img alt="inline" src=\'data:image/png;base64,' . $base64 . '\'>',
                'thumbnail' => UploadedFile::fake()->image('thumbnail.jpg'),
            ])
            ->assertRedirect(route('admin.berita.index'));

        $berita = Berita::where('judul', 'Berita dengan gambar konten')->firstOrFail();

        $this->assertSame(2, substr_count($berita->isi, '/media/berita/'));
        $this->assertStringNotContainsString('data:image/png;base64,', $berita->isi);
        $this->assertCount(2, Storage::disk('public')->files('berita'));
    }

    public function test_admin_can_edit_a_berita_without_changing_its_existing_thumbnail(): void
    {
        $admin = $this->admin();
        Storage::fake('public');
        Storage::disk('public')->put('berita/thumbnail/existing.jpg', 'fake-image');

        $berita = Berita::create([
            'thumbnail' => 'berita/thumbnail/existing.jpg',
            'judul' => 'Judul Lama',
            'isi' => '<p>Isi lama.</p>',
            'slug' => 'judul-lama',
            'user_id' => $admin->id,
            'status' => 'published',
        ]);

        $this->actingAs($admin)
            ->put(route('admin.berita.update', $berita), [
                'action' => 'publish',
                'judul' => 'Judul Baru',
                'isi' => '<p>Isi diperbarui.</p>',
            ])
            ->assertRedirect(route('admin.berita.show', $berita));

        $this->assertDatabaseHas('berita', [
            'id' => $berita->id,
            'judul' => 'Judul Baru',
            'slug' => 'judul-baru',
            'thumbnail' => 'berita/thumbnail/existing.jpg',
            'status' => 'published',
        ]);

        Storage::disk('public')->assertExists('berita/thumbnail/existing.jpg');
    }

    public function test_editing_to_a_title_used_by_another_berita_gets_a_unique_slug(): void
    {
        $admin = $this->admin();

        $first = Berita::create([
            'thumbnail' => null,
            'judul' => 'Judul Tujuan',
            'isi' => '<p>Isi.</p>',
            'slug' => 'judul-tujuan',
            'user_id' => $admin->id,
            'status' => 'published',
        ]);

        Storage::fake('public');
        Storage::disk('public')->put('berita/thumbnail/second.jpg', 'fake-image');

        $second = Berita::create([
            'thumbnail' => 'berita/thumbnail/second.jpg',
            'judul' => 'Judul Kedua',
            'isi' => '<p>Isi.</p>',
            'slug' => 'judul-kedua',
            'user_id' => $admin->id,
            'status' => 'published',
        ]);

        $this->actingAs($admin)
            ->put(route('admin.berita.update', $second), [
                'action' => 'publish',
                'judul' => 'Judul Tujuan',
                'isi' => '<p>Isi diperbarui.</p>',
            ])
            ->assertRedirect(route('admin.berita.show', $second));

        $this->assertDatabaseHas('berita', [
            'id' => $first->id,
            'slug' => 'judul-tujuan',
        ]);
        $this->assertDatabaseHas('berita', [
            'id' => $second->id,
            'slug' => 'judul-tujuan-2',
        ]);
    }
}
