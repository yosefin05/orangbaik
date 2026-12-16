<?php

namespace Tests\Feature;

use App\Models\Berita;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DraftContentVisibilityTest extends TestCase
{
    use RefreshDatabase;
    public function test_public_news_pages_and_sitemap_never_expose_drafts(): void
    {
        $author = User::factory()->create();

        Berita::create([
            'thumbnail' => 'berita/published.jpg',
            'judul' => 'Berita yang Sudah Terbit',
            'isi' => '<p>Konten publik.</p>',
            'slug' => 'berita-sudah-terbit',
            'custom_slug' => null,
            'user_id' => $author->id,
            'status' => 'published',
        ]);

        Berita::create([
            'thumbnail' => 'berita/draft.jpg',
            'judul' => 'Berita Rahasia Draft',
            'isi' => '<p>Konten yang belum diterbitkan.</p>',
            'slug' => 'berita-rahasia-draft',
            'custom_slug' => null,
            'user_id' => $author->id,
            'status' => 'draft',
        ]);

        $this->get('/berita')
            ->assertOk()
            ->assertSee('Berita yang Sudah Terbit')
            ->assertDontSee('Berita Rahasia Draft');

        $this->get('/berita/berita-sudah-terbit')
            ->assertOk()
            ->assertSee('Berita yang Sudah Terbit');

        $this->get('/berita/berita-rahasia-draft')->assertNotFound();

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('berita-sudah-terbit')
            ->assertDontSee('berita-rahasia-draft');
    }
}
