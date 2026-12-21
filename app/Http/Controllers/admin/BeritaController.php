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
        $berita = Berita::with(['user'])->latest()->paginate(10);

        return view('admin.berita.index', compact('berita'));
    }

    public function create()
    {
        return view('admin.berita.create');
    }

    public function show(Berita $beritum)
    {
        $beritum->load('user');

        return view('admin.berita.show', ['berita' => $beritum]);
    }

    public function store(Request $request)
    {
        $isDraft = $request->input('action') === 'draft';
        $request->merge([
            'custom_slug' => $request->filled('custom_slug')
                ? Str::slug($request->input('custom_slug'))
                : null,
        ]);

        $validated = $request->validate([
            'thumbnail' => ($isDraft ? 'nullable' : 'required') . '|image|max:2048',
            'judul' => 'required|string|max:255',
            'isi' => ($isDraft ? 'nullable' : 'required') . '|string',
            'custom_slug' => 'nullable|alpha_dash|unique:berita,custom_slug',
        ]);

        DB::transaction(function () use ($request, $validated) {
            $thumbnail = $request->hasFile('thumbnail')
                ? $request->file('thumbnail')->store('berita/thumbnail', 'public')
                : null;

            if ($request->hasFile('thumbnail') && !$thumbnail) {
                throw ValidationException::withMessages([
                    'thumbnail' => 'Thumbnail gagal diunggah. Silakan coba lagi.',
                ]);
            }

            $isi = $this->processImages($request->input('isi') ?? '');

            Berita::create([
                'thumbnail' => $thumbnail,
                'judul' => $validated['judul'],
                'isi' => RichText::clean($isi),
                'slug' => $this->uniqueSlug(Str::slug($validated['judul']) ?: 'berita'),
                'custom_slug' => $validated['custom_slug'] ?: null,
                'user_id' => Auth::id(),
                'status' => $request->input('action') === 'draft' ? 'draft' : 'published',
            ]);
        });

        return redirect()
            ->route('admin.berita.index')
            ->with('success', 'Berita berhasil ditambahkan');
    }

    public function edit(Berita $beritum)
    {
        return view('admin.berita.edit', ['berita' => $beritum]);
    }

    public function update(Request $request, Berita $beritum)
    {
        $isDraft = $request->input('action') === 'draft';
        $request->merge([
            'custom_slug' => $request->filled('custom_slug')
                ? Str::slug($request->input('custom_slug'))
                : null,
        ]);

        $validated = $request->validate([
            'thumbnail' => [($isDraft || $beritum->thumbnail) ? 'nullable' : 'required', 'image', 'max:2048'],
            'judul' => 'required|string|max:255',
            'isi' => ($isDraft ? 'nullable' : 'required') . '|string',
            'custom_slug' => 'nullable|alpha_dash|unique:berita,custom_slug,' . $beritum->id,
        ]);

        $isi = $this->processImages($request->input('isi') ?? '');
        $data = [
            'judul' => $validated['judul'],
            'isi' => RichText::clean($isi),
            'slug' => $this->uniqueSlug(Str::slug($validated['judul']) ?: 'berita', $beritum->id),
            'custom_slug' => $validated['custom_slug'] ?: null,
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

        return redirect()
            ->route('admin.berita.show', $beritum)
            ->with('success', 'Berita berhasil diperbarui');
    }

    /**
     * Keep the database's unique slug constraint from turning duplicate titles
     * into an HTTP 500 during create or edit.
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

    private function processImages(string $html): string
    {
        // Use a delimiter that does not conflict with the MIME path; encode apostrophes as \\x27.
        $pattern = '~<img([^>]+)src=["\\x27]data:image/(jpeg|jpg|png|webp);base64,([^"\\x27]+)["\\x27]([^>]*)>~i';

        $processed = preg_replace_callback(
            $pattern,
            function ($matches) {
                $attributesBefore = $matches[1];
                $extension = strtolower($matches[2]);
                $base64 = $matches[3];
                $attributesAfter = $matches[4];

                $imageData = base64_decode($base64, true);
                if ($imageData === false) {
                    throw ValidationException::withMessages([
                        'isi' => 'Gambar di dalam konten tidak valid. Silakan unggah ulang.',
                    ]);
                }

                $imageInfo = @getimagesizefromstring($imageData);
                $allowedMimeTypes = [
                    'image/jpeg' => 'jpeg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                ];
                $mimeType = $imageInfo['mime'] ?? null;
                if (!isset($allowedMimeTypes[$mimeType])) {
                    throw ValidationException::withMessages([
                        'isi' => 'Format gambar di dalam konten tidak didukung.',
                    ]);
                }
                $extension = $allowedMimeTypes[$mimeType];

                $filename = Str::uuid() . '.' . $extension;
                $path = 'berita/' . $filename;

                if (!Storage::disk('public')->put($path, $imageData)) {
                    throw ValidationException::withMessages([
                        'isi' => 'Gambar di dalam konten gagal disimpan. Silakan unggah ulang.',
                    ]);
                }

                $url = '/storage/' . ltrim($path, '/');

                return '<img' . $attributesBefore . 'src="' . $url . '"' . $attributesAfter . '>';
            },
            $html
        );

        if ($processed === null) {
            throw ValidationException::withMessages([
                'isi' => 'Gambar di dalam konten tidak dapat diproses. Silakan unggah ulang gambar tersebut.',
            ]);
            /*
                'Gagal memproses gambar berita: ' . preg_last_error_msg()
            */
        }

        return $processed;
    }

    public function destroy(Berita $beritum)
    {
        Storage::disk('public')->delete($beritum->thumbnail);
        $beritum->delete();

        return redirect()
            ->route('admin.berita.index')
            ->with('success', 'Berita berhasil dihapus');
    }
}
