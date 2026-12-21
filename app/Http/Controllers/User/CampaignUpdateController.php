<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Campaign_Update;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CampaignUpdateController extends Controller
{
    /**
     * Verifikasi apakah user berhak mengelola update campaign ini.
     * Berhak jika: owner campaign (penggalang dana) atau admin.
     */
    private function authorizedCampaign(string $slug): Campaign
    {
        $campaign = Campaign::where('slug', $slug)
            ->orWhere('custom_slug', $slug)
            ->firstOrFail();

        if (auth()->user()->isAdmin()) {
            return $campaign;
        }

        $penggalang = auth()->user()->penggalangDana;
        if ($penggalang && $campaign->penggalang_dana_id === $penggalang->id) {
            return $campaign;
        }

        abort(403, 'Anda tidak memiliki hak akses untuk mengelola update campaign ini.');
    }

    public function create($slug)
    {
        $campaign = $this->authorizedCampaign($slug);

        return view('pages.campaign.update.create', compact('campaign'));
    }

    public function store(Request $request, $slug)
    {
        $isDraft = $request->input('action') === 'draft';
        $campaign = $this->authorizedCampaign($slug);

        $request->validate([
            'judul_update' => 'required|string|max:255',
            'isi_update' => ($isDraft ? 'nullable' : 'required') . '|string',
        ]);

        // Simpan update
        $isiUpdate = $this->processImages(($request->input('isi_update') ?? ''));

        $update = Campaign_Update::create([
            'campaign_id' => $campaign->id,
            'user_id' => Auth::id(),
            'judul_update' => $request->judul_update,
            'isi_update' => RichText::clean($isiUpdate),
            'status' => $request->input('action') === 'draft' ? 'draft' : 'published',
        ]);

        return redirect()
            ->route($update->status === 'draft' ? 'campaign.update.edit' : 'campaign.show',
                $update->status === 'draft' ? [$campaign->slug, $update->id] : $campaign->slug)
            ->with('success', $update->status === 'draft' ? 'Draft update berhasil disimpan.' : 'Update berhasil ditambahkan!');
    }

    /**
     * Show edit form
     */
    public function edit($slug, $id)
    {
        $campaign = $this->authorizedCampaign($slug);

        $query = Campaign_Update::where('campaign_id', $campaign->id)
            ->where('id', $id);

        if (!Auth::user()->isAdmin()) {
            $query->where('user_id', Auth::id());
        }

        $update = $query->firstOrFail();

        return view('pages.campaign.update.edit', compact('campaign', 'update'));
    }

    /**
     * Update the update
     */
    public function update(Request $request, $slug, $id)
    {
        $isDraft = $request->input('action') === 'draft';
        $campaign = $this->authorizedCampaign($slug);

        $query = Campaign_Update::where('campaign_id', $campaign->id)
            ->where('id', $id);

        if (!Auth::user()->isAdmin()) {
            $query->where('user_id', Auth::id());
        }

        $update = $query->firstOrFail();

        $request->validate([
            'judul_update' => 'required|string|max:255',
            'isi_update' => ($isDraft ? 'nullable' : 'required') . '|string',
        ]);

        // Update data
        $isiUpdate = $this->processImages(($request->input('isi_update') ?? ''));

        $update->update([
            'judul_update' => $request->judul_update,
            'isi_update' => RichText::clean($isiUpdate),
            'status' => $request->input('action') === 'draft' ? 'draft' : 'published',
        ]);

        return redirect()
            ->route($update->status === 'draft' ? 'campaign.update.edit' : 'campaign.show',
                $update->status === 'draft' ? [$campaign->slug, $update->id] : $campaign->slug)
            ->with('success', $update->status === 'draft' ? 'Draft update berhasil diperbarui.' : 'Update berhasil diperbarui!');
    }


    private function processImages(string $html): string
{
    $pattern = '~<img\b([^>]*?)\bsrc=(["\'])data:image/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+\/=]+)\2([^>]*)>~i';

    $result = preg_replace_callback(
        $pattern,
        function ($matches) {
            $attributesBefore = $matches[1];
            $extension = strtolower($matches[2]);
            $base64 = $matches[3];
            $attributesAfter = $matches[4];

            // Normalisasi JPG
            if ($extension === 'jpg') {
                $extension = 'jpeg';
            }

            // Decode Base64
            $imageData = base64_decode($base64, true);

            if ($imageData === false) {
                throw ValidationException::withMessages([
                    'content' => 'Gambar di dalam konten tidak valid. Silakan unggah ulang.',
                ]);
            }

            // Pastikan data benar-benar gambar
            $imageInfo = @getimagesizefromstring($imageData);

            if ($imageInfo === false) {
                throw ValidationException::withMessages([
                    'content' => 'Data gambar di dalam konten tidak valid. Silakan unggah ulang.',
                ]);
            }

            // Pastikan MIME sesuai dengan format yang diizinkan
            $allowedMimeTypes = [
                'image/jpeg' => 'jpeg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];

            $mimeType = $imageInfo['mime'] ?? null;

            if (!isset($allowedMimeTypes[$mimeType])) {
                return $matches[0];
            }

            $extension = $allowedMimeTypes[$mimeType];

            // Nama file unik
            $filename = Str::uuid() . '.' . $extension;

            // Simpan ke storage/app/public/campaign-updates
            $path = 'campaign-updates/' . $filename;

            if (!Storage::disk('public')->put($path, $imageData)) {
                throw ValidationException::withMessages([
                    'content' => 'Gambar di dalam konten gagal disimpan. Silakan unggah ulang.',
                ]);
            }

            // URL yang disimpan ke database
            $url = '/storage/' . ltrim($path, '/');

            return '<img'
                . $attributesBefore
                . 'src="' . $url . '"'
                . $attributesAfter
                . '>';
        },
        $html
    );

    // preg_replace_callback() bisa mengembalikan null kalau PCRE gagal.
    // Jangan sampai null keluar dari method yang return type-nya string.
    return $result ?? $html;
}

    public function destroy($slug, $id)
    {
        $campaign = $this->authorizedCampaign($slug);

        $query = Campaign_Update::where('campaign_id', $campaign->id)
            ->where('id', $id);

        if (!Auth::user()->isAdmin()) {
            $query->where('user_id', Auth::id());
        }

        $update = $query->firstOrFail();

        $update->delete();

        return back()->with('success', 'Update berhasil dihapus.');
    }
}