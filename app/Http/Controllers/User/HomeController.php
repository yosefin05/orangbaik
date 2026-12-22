<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Kategori;
use App\Models\Testimoni;
use App\Models\Berita;
use Illuminate\Http\Request;
use Carbon\Carbon;

class HomeController extends Controller
{
    public function index(Request $request)
    {
        $testimoni = Testimoni::inRandomOrder()->take(5)->get();
        $kategori = Kategori::all();
        $berita = Berita::where('status', 'published')->latest()->take(5)->get();

        $now = Carbon::now();

        // tampilkan campaign aktif
        $query = Campaign::with(['penggalangDana', 'kategori', 'filter'])
            ->withSum(['donasi as settled_donations_sum' => function ($donasiQuery) {
                $donasiQuery->whereHas('pembayaran', fn ($paymentQuery) =>
                    $paymentQuery->where('transaction_status', 'settlement')
                );
            }], 'nominal')
            ->withCount(['donasi as settled_donations_count' => function ($donasiQuery) {
                $donasiQuery->whereHas('pembayaran', fn ($paymentQuery) =>
                    $paymentQuery->where('transaction_status', 'settlement')
                );
            }])
            ->where('publication_status', 'published')
            ->where('is_active', true)
            ->where('tanggal_mulai', '<=', $now)
            ->where(function ($query) use ($now) {
                $query->whereNull('tanggal_berakhir')
                    ->orWhere('tanggal_berakhir', '>=', $now);
            });

        // Hanya tampilkan campaign yang approved atau regular
        $query->where(function ($q) {
            $q->where('campaign_type', 'regular')
                ->orWhere('approval_status', 'approved')
                ->orWhereNull('approval_status');
        });

        if ($request->filled('q')) {
            $keyword = trim($request->input('q'));
            $query->where(function ($q) use ($keyword) {
                $q->where('judul', 'like', '%' . $keyword . '%')
                    ->orWhereHas('penggalangDana', fn ($penggalang) =>
                        $penggalang->where('nama_penggalang', 'like', '%' . $keyword . '%'));
            });
        }

        // Hero campaign dipilih secara eksplisit oleh admin (maksimal 5).
        // Tidak ada fallback kategori agar konten hero selalu sesuai kurasi admin.
        $heroCampaigns = Campaign::with('penggalangDana')
            ->where('publication_status', 'published')
            ->where('is_featured_hero', true)
            ->where('is_active', true)
            ->where('tanggal_mulai', '<=', $now)
            ->where(function ($query) use ($now) {
                $query->whereNull('tanggal_berakhir')
                    ->orWhere('tanggal_berakhir', '>=', $now);
            })
            ->where(function ($query) {
                $query->where('campaign_type', 'regular')
                    ->orWhere('approval_status', 'approved');
            })
            ->orderBy('hero_sort_order')
            ->latest()
            ->take(5)
            ->get();

        // DARURAT (emergency + approved + aktif)
        $darurat = (clone $query)
            ->where('campaign_type', 'emergency')
            ->where('approval_status', 'approved')
            ->latest()
            ->take(12)
            ->get();

        // PEMBERDAYAAN (sustainable + approved + aktif)
        $pemberdayaan = (clone $query)
            ->where('campaign_type', 'sustainable')
            ->where('approval_status', 'approved')
            ->latest()
            ->take(12)
            ->get();

        // CAMPAIGN TERBARU (2 item untuk grid kecil)
        $campaignTerbaru = (clone $query)
            ->latest()
            ->take(2)
            ->get();

        // Daftar semua campaign aktif tetap dipakai oleh bagian filter/list di Beranda.
        // Query ini sekarang hanya membawa agregat settlement, bukan seluruh riwayat donasi.
        $campaignAktif = (clone $query)->latest()->get();

        if ($request->filled('kategori')) {
            $query->where('kategori_id', $request->kategori);
        }



        $campaigns = (clone $query)
            ->where('campaign_type', 'regular')
            ->latest()
            ->paginate(12)
            ->withQueryString();

        // Ringkasan publik: hanya donasi yang sudah terverifikasi (settlement).
        $settled = \App\Models\Donasi::query()
            ->whereHas('pembayaran', fn ($q) => $q->where('transaction_status', 'settlement'))
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(nominal), 0) as amount')
            ->first();
        $stats = [
            'donations' => (int) $settled->c,
            'amount' => (int) $settled->amount,
            'campaigns' => $campaignAktif->count(),
        ];

        return view('pages.home', compact(
            'stats',
            'testimoni',
            'kategori',
            'berita',
            'campaigns',
            'heroCampaigns',
            'darurat',
            'pemberdayaan',
            'campaignTerbaru',
            'campaignAktif',
            'campaigns'
        ));
    }
}
