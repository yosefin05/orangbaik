<?php

declare(strict_types=1);

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Campaign_Fundraiser;
use App\Models\Campaign_Fundraiser_Alias;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

class FundraiserController extends Controller
{
    public function store($slug, Request $request)
    {
        // Cari campaign berdasarkan slug atau custom_slug
        $campaign = Campaign::where('slug', $slug)
            ->orWhere('custom_slug', $slug)
            ->firstOrFail();

        abort_unless($campaign->publication_status === 'published' && $campaign->is_active && $campaign->isApproved(), 404);

        // Satu user hanya boleh memiliki satu record fundraiser per campaign.
        // Jika record lama nonaktif, aktifkan kembali record yang sama agar tidak membuat duplikat.
        $existingFundraiser = Campaign_Fundraiser::where('campaign_id', $campaign->id)
            ->where('user_id', Auth::id())
            ->first();

        if ($existingFundraiser?->status === 'active') {
            return back()->with('error', 'Anda sudah menjadi fundraiser aktif untuk campaign ini.');
        }

        if ($existingFundraiser) {
            $existingFundraiser->update(['status' => 'active']);

            return back()->with([
                'success' => 'Keanggotaan fundraiser kamu diaktifkan kembali.',
                'show_fundraiser_modal' => true,
                'referral_code' => $existingFundraiser->referral_code,
                'referral_url' => $existingFundraiser->referral_url,
                'fundraiser_name' => Auth::user()->name,
                'fundraiser_avatar' => Auth::user()->foto_profil ?? 'assets/logo-icon.png',
            ]);
        }

        // Fundraiser adalah peran/partisipasi yang berdiri sendiri.
        // Tidak mensyaratkan akun memiliki profil Penggalang Dana.

        $request->merge([
            'alias' => $request->filled('alias') ? Str::slug($request->alias) : null,
        ]);
        $validated = $request->validate(['alias' => array_merge(['nullable'], array_slice(Campaign_Fundraiser::aliasRules(), 1))]);
        $alias = $validated['alias'] ?? null;

        // Validasi di atas hanya pemeriksaan awal. Unique index (campaign_id + user_id, alias,
        // referral_code) tetap menjadi pengaman terakhir saat dua request berjalan bersamaan,
        // jadi benturan di sini harus berujung pesan yang jelas, bukan error 500.
        $fundraiser = null;
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                $fundraiser = DB::transaction(fn () => Campaign_Fundraiser::create([
                    'campaign_id' => $campaign->id,
                    'user_id' => Auth::id(),
                    'referral_code' => 'REF-' . strtoupper(Str::random(8)),
                    'alias' => $alias,
                    'status' => 'active',
                ]));

                break;
            } catch (\Illuminate\Database\QueryException $exception) {
                $alreadyJoined = Campaign_Fundraiser::where('campaign_id', $campaign->id)
                    ->where('user_id', Auth::id())
                    ->exists();

                if ($alreadyJoined) {
                    return back()->with('error', 'Kamu sudah terdaftar sebagai fundraiser untuk campaign ini.');
                }

                if ($alias !== null && Campaign_Fundraiser::where('alias', $alias)->exists()) {
                    return back()
                        ->withErrors(['alias' => 'Alias tersebut baru saja dipakai orang lain. Silakan pilih alias lain.'])
                        ->withInput();
                }

                // Alias otomatis atau kode referral dapat bertabrakan pada request bersamaan.
                // Coba ulang dengan nilai baru; jika tetap terkena unique constraint,
                // tampilkan validasi yang bisa ditindaklanjuti, bukan halaman error database.
                if ($attempt === 3) {
                    $sqlState = $exception->errorInfo[0] ?? null;
                    $databaseMessage = strtolower($exception->getMessage());
                    $isUniqueConflict = in_array($sqlState, ['23000', '23505'], true)
                        && (
                            str_contains($databaseMessage, 'unique')
                            || str_contains($databaseMessage, 'duplicate')
                        );

                    if ($isUniqueConflict) {
                        return back()
                            ->withErrors(['alias' => 'Tautan referral tersebut baru saja digunakan. Silakan pilih alias lain atau coba lagi.'])
                            ->withInput();
                    }

                    // Jangan menyamarkan kegagalan database lain sebagai konflik referral.
                    throw $exception;
                }
            }
        }

        // Generate QR Code
        $this->generateQr($fundraiser);

        return back()->with([
            'success' => 'Selamat! Anda sekarang menjadi fundraiser untuk campaign ini.',
            'show_fundraiser_modal' => true,
            'referral_code' => $fundraiser->referral_code,
            'referral_url' => $fundraiser->referral_url,
            'fundraiser_name' => Auth::user()->name,
            'fundraiser_avatar' => Auth::user()->foto_profil ?? 'assets/logo-icon.png',
        ]);
    }

    public function showReferral(string $campaignSlug, string $fundraiserAlias)
    {
        $campaign = Campaign::where('custom_slug', $campaignSlug)
            ->orWhere('slug', $campaignSlug)
            ->firstOrFail();

        $fundraiser = Campaign_Fundraiser::with('campaign')
            ->where('campaign_id', $campaign->id)
            ->where('alias', $fundraiserAlias)
            ->where('status', 'active')
            ->firstOrFail();

        abort_unless($campaign->publication_status === 'published' && $campaign->is_active && $campaign->isApproved(), 404);

        session()->put('campaign_referral.' . $fundraiser->campaign_id, $fundraiser->referral_code);

        return app(CampaignController::class)->show($campaign->getRouteSlug());
    }

    public function track(string $alias)
    {
        $fundraiser = Campaign_Fundraiser::with('campaign')
            ->where('alias', $alias)->where('status', 'active')->first();

        if (!$fundraiser) {
            $history = Campaign_Fundraiser_Alias::with('fundraiser.campaign')
                ->where('alias', $alias)
                ->where('alias_type', 'referral')
                ->firstOrFail();
            $fundraiser = $history->fundraiser;
        }

        return $this->activateReferral($fundraiser);
    }

    public function trackShort(string $alias)
    {
        $fundraiser = Campaign_Fundraiser::with('campaign')
            ->where('short_alias', $alias)->where('status', 'active')->first();

        if (!$fundraiser) {
            $history = Campaign_Fundraiser_Alias::with('fundraiser.campaign')
                ->where('alias', $alias)
                ->where('alias_type', 'short')
                ->firstOrFail();
            $fundraiser = $history->fundraiser;
        }

        abort_unless(
            $fundraiser?->status === 'active'
                && $fundraiser->campaign?->publication_status === 'published'
                && $fundraiser->campaign?->publication_status === 'published'
                && $fundraiser->campaign?->is_active
                && $fundraiser->campaign?->isApproved(),
            404
        );

        return redirect($fundraiser->referral_url);
    }

    private function activateReferral(?Campaign_Fundraiser $fundraiser)
    {
        abort_unless(
            $fundraiser?->status === 'active'
                && $fundraiser->campaign?->publication_status === 'published'
                && $fundraiser->campaign?->is_active
                && $fundraiser->campaign?->isApproved(),
            404
        );
        session()->put('campaign_referral.' . $fundraiser->campaign_id, $fundraiser->referral_code);

        return redirect($fundraiser->campaign->public_url);
    }

    public function updateShortAlias(Request $request, Campaign_Fundraiser $fundraiser)
    {
        abort_unless((int) $fundraiser->user_id === (int) Auth::id(), 403);

        $request->merge([
            'short_alias' => $request->filled('short_alias')
                ? Str::slug($request->input('short_alias'))
                : null,
        ]);

        $validated = $request->validate([
            'short_alias' => Campaign_Fundraiser::shortAliasRules($fundraiser->id),
        ]);

        $shortAlias = $validated['short_alias'] ?? null;

        try {
            DB::transaction(function () use ($fundraiser, $shortAlias): void {
                if ($fundraiser->short_alias !== $shortAlias) {
                    if ($fundraiser->short_alias) {
                        Campaign_Fundraiser_Alias::firstOrCreate(
                            ['alias' => $fundraiser->short_alias],
                            ['campaign_fundraiser_id' => $fundraiser->id, 'alias_type' => 'short']
                        );
                    }

                    $fundraiser->update(['short_alias' => $shortAlias]);
                }
            });
        } catch (\Illuminate\Database\QueryException $exception) {
            $sqlState = $exception->errorInfo[0] ?? null;
            $databaseMessage = strtolower($exception->getMessage());
            $isUniqueConflict = in_array($sqlState, ['23000', '23505'], true)
                && (
                    str_contains($databaseMessage, 'unique')
                    || str_contains($databaseMessage, 'duplicate')
                );

            if (!$isUniqueConflict) {
                throw $exception;
            }

            return back()
                ->withErrors(['short_alias' => 'Alias pendek tersebut baru saja digunakan atau berbenturan dengan URL lain. Silakan pilih alias berbeda.'])
                ->withInput();
        }

        return back()->with('success', 'Alias pendek berhasil diperbarui.');
    }

    public function destroy($slug)
    {
        $campaign = Campaign::where('slug', $slug)
            ->orWhere('custom_slug', $slug)
            ->firstOrFail();

        $fundraiser = Campaign_Fundraiser::where('campaign_id', $campaign->id)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        // Nonaktifkan, jangan hapus. Menghapus record ini mengosongkan donasi.fundraiser_id
        // (nullOnDelete), menghapus riwayat alias (cascade), dan membebaskan alias lama untuk
        // dipakai orang lain. Bergabung lagi akan mengaktifkan kembali record yang sama,
        // jadi kode referral dan file QR-nya juga dibiarkan.
        $fundraiser->update(['status' => 'inactive']);

        return back()->with('success', 'Anda telah berhenti menjadi fundraiser.');
    }

    private function generateQr(Campaign_Fundraiser $fundraiser): void
    {
        try {
            Storage::disk('public')->makeDirectory('qrcode');

            $fileName = 'qrcode/' . $fundraiser->referral_code . '.svg';

            Storage::disk('public')->put(
                $fileName,
                QrCode::format('svg')->size(300)->margin(1)->generate($fundraiser->referral_url)
            );

            $fundraiser->update(['qr_path' => $fileName]);
        } catch (\Exception $e) {
            Log::error('QR generation failed.', [
                'fundraiser_id' => $fundraiser->id,
                'exception_class' => get_class($e),
            ]);
        }
    }
}
