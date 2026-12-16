<?php

namespace Tests\Feature;

use App\Support\RichText;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicRichTextMediaTest extends TestCase
{
    public function test_rich_text_rewrites_storage_urls_to_the_application_media_route(): void
    {
        $html = RichText::clean('<p><img src="/storage/campaign/gambar/example.png" alt="Campaign"></p>');

        $this->assertStringContainsString('/media/campaign/gambar/example.png', $html);
        $this->assertStringNotContainsString('/storage/campaign/gambar/example.png', $html);
    }

    public function test_rich_text_preserves_safe_font_size_and_text_color_formatting(): void
    {
        $html = RichText::clean('<p><font size="4" color="#ff0000">Formatted text</font></p>');

        $this->assertStringContainsString('font-size: 18px', $html);
        $this->assertStringContainsString('color: #ff0000', $html);
        $this->assertStringContainsString('Formatted text', $html);
    }

    public function test_rich_text_strips_unsafe_inline_styles(): void
    {
        $html = RichText::clean('<p style="background:url(javascript:alert(1));color:red">Safe text</p>');

        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('background', $html);
    }

    public function test_public_media_route_streams_files_from_the_public_disk(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('berita/example.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=',
            true
        ));

        $response = $this->get('/media/berita/example.png');

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringContainsString('public', strtolower((string) $response->headers->get('Cache-Control')));
    }

    public function test_storage_url_fallback_streams_public_files_when_the_symlink_is_unavailable(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('campaign/cover.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=',
            true
        ));

        $this->get('/storage/campaign/cover.png')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_public_media_endpoints_never_serve_legacy_transfer_proofs(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('bukti-transfer/legacy-proof.jpg', 'private payment evidence');

        $this->get('/media/bukti-transfer/legacy-proof.jpg')->assertNotFound();
        $this->get('/storage/bukti-transfer/legacy-proof.jpg')->assertNotFound();
    }

    public function test_public_media_route_rejects_path_traversal_and_missing_files(): void
    {
        $this->get('/media/../../.env')->assertNotFound();
        $this->get('/storage/../../.env')->assertNotFound();
        $this->get('/media/berita/not-found.png')->assertNotFound();
    }
}
