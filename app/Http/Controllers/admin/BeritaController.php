<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\Berita;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BeritaController extends Controller
{
    public function index()
    {
        $berita = Berita::with([
            'user'
        ])
            ->latest()
            ->paginate(10);

        return view(
            'admin.berita.index',
            compact('berita')
        );
    }

    public function create()
    {
        return view('admin.berita.create');
    }

    public function show(Berita $beritum)
    {
        $beritum->load('user');

        return view('admin.berita.show', [
            'berita' => $beritum,
        ]);
    }

    public function store(Request $request)
    {
        $isDraft = $request->input('action') === 'draft';
        $request->validate(
            [
                'thumbnail' => ($isDraft ? 'nullable' : 'required') . '|image|max:2048',
                'judul' => 'required|string|max:255',
                'isi' => ($isDraft ? 'nullable' : 'required') . '|string',
                'custom_slug' => 'nullable|alpha_dash|unique:berita,custom_slug',
            ]
        );

        DB::transaction(function () use ($request) {

            $thumbnail = $request->hasFile('thumbnail')
                ? $request->file('thumbnail')->store('berita/thumbnail', 'public')
                : null;
            if ($request->hasFile('thumbnail') && !$thumbnail) {
                throw ValidationException::withMessages([
                    'thumbnail' => 'Thumbnail gagal diunggah. Silakan coba lagi.',
                ]);
            }

            $isi = $this->processImages(($request->input('isi') ?? ''));

            $berita = Berita::create([
                'thumbnail' => $thumbnail,
                'judul' => $request->judul,
                'isi' => RichText::clean($isi),
                'slug' => $this->uniqueSlug(Str::slug($request->judul) ?: 'berita'),
                'custom_slug' => $request->custom_slug ? Str::slug($request->custom_slug) : null,
                'user_id' => Auth::id(),
                'status' => $request->input('action') === 'draft' ? 'draft' : 'published',
            ]);

        });

        return redirect($this->returnTo(request(), route('admin.berita.index')))
            ->with(
                'success',
                'Berita berhasil ditambahkan'
            );
    }

    public function edit(Berita $beritum)
    {
        return view(
            'admin.berita.edit',
            [
                'berita' => $beritum
            ]
        );
    }

    public function update(
        Request $request,
        Berita $beritum
    ) {
        $isDraft = $request->input('action') === 'draft';
        $request->validate(
            [
                'thumbnail' => [($isDraft || $beritum->thumbnail) ? 'nullable' : 'required', 'image', 'max:2048'],
                'judul' => 'required|max:255',
                'isi' => ($isDraft ? 'nullable' : 'required') . '|string',
                'custom_slug' => 'nullable|alpha_dash|unique:berita,custom_slug,' . $beritum->id,
            ]
        );

        $isi = $this->processImages(($request->input('isi') ?? ''));

        $data = [
            'judul' => $request->judul,
            'isi' => RichText::clean($isi),
            'slug' => $this->uniqueSlug(Str::slug($request->judul) ?: 'berita', $beritum->id),
            'custom_slug' => $request->custom_slug ? Str::slug($request->custom_slug) : null,
            'status' => $request->input('action') === 'draft' ? 'draft' : 'published',
        ];

        $oldThumbnail = null;
        if ($request->hasFile('thumbnail')) {
            $newThumbnail = $request->file('thumbnail')->store('berita/thumbnail', 'public');
            if (!$newThumbnail) {
                throw ValidationException::withMessages([
                    'thumbnail' => 'Thumbnail baru gagal diunggah. Gambar lama tetap dipertahankan.',
                ]);
            }
            $oldThumbnail = $beritum->thumbnail;
            $data['thumbnail'] = $newThumbnail;
        }

        $beritum->update($data);

        if ($oldThumbnail) {
            Storage::disk('public')->delete($oldThumbnail);
        }

        return redirect($this->returnTo($request, route('admin.berita.show', $beritum)))
            ->with(
                'success',
                'Berita berhasil diperbarui'
            );
    }

    private function processImages(string $html): string
    {
        $pattern = '~<img\b([^>]*?)\bsrc=(["\'])data:image/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+\/=]+)\2([^>]*)>~i';

        $processed = preg_replace_callback(
            $pattern,
            function ($matches) {
                $attributesBefore = $matches[1];
                $extension = strtolower($matches[3]);
                $base64 = $matches[4];
                $attributesAfter = $matches[5];

                // Decode Base64
                $imageData = base64_decode($base64, true);

                // Kalau gagal decode, biarkan gambar seperti semula
                if ($imageData === false) {
                    throw ValidationException::withMessages([
                        'content' => 'Gambar di dalam konten tidak valid. Silakan unggah ulang.',
                    ]);
                }

                // Pastikan ekstensi valid
                $imageInfo = @getimagesizefromstring($imageData);
                $allowedMimeTypes = [
                    'image/jpeg' => 'jpeg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                ];
                $mimeType = $imageInfo['mime'] ?? null;
                if (!isset($allowedMimeTypes[$mimeType])) {
                    throw ValidationException::withMessages([
                        'content' => 'Format gambar di dalam konten tidak didukung.',
                    ]);
                }
                $extension = $allowedMimeTypes[$mimeType];

                // Buat nama file unik
                $filename = Str::uuid() . '.' . $extension;

                // Simpan ke storage/app/public/berita
                $path = 'berita/' . $filename;

                if (!Storage::disk('public')->put($path, $imageData)) {
                    throw ValidationException::withMessages([
                        'content' => 'Gambar di dalam konten gagal disimpan. Silakan unggah ulang.',
                    ]);
                }

                // URL yang akan disimpan di database
                $url = '/storage/' . ltrim($path, '/');
                return '<img'
                    . $attributesBefore
                    . 'src="' . $url . '"'
                    . $attributesAfter
                    . '>';
            },
            $html
        );

        if ($processed === null) {
            \Illuminate\Support\Facades\Log::error('Gagal memproses gambar berita.', [
                'preg_error' => preg_last_error_msg(),
            ]);

            throw ValidationException::withMessages([
                'isi' => 'Gambar di dalam konten tidak dapat diproses. Silakan unggah ulang gambar tersebut.',
            ]);
        }

        return $processed;
    }
    /**
     * Generate a unique internal slug without changing existing records.
     */
    private function uniqueSlug(string $baseSlug, ?int $ignoreId = null): string
    {
        $slug = $baseSlug;
        $suffix = 2;

        while (Berita::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = $baseSlug . '-' . $suffix;
            $suffix++;
        }

        return $slug;
    }

    public function destroy(Berita $beritum)
    {
        Storage::disk('public')
            ->delete($beritum->thumbnail);

        $beritum->delete();

        return redirect($this->returnTo(request(), route('admin.berita.index')))
            ->with(
                'success',
                'Berita berhasil dihapus'
            );
    }
}