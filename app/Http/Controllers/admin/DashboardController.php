<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Campaign;
use App\Models\Penggalang_Dana;
use App\Models\Berita;
use App\Models\Campaign_Fundraiser;
use App\Models\Komentar;
use App\Models\Filter;
use App\Models\Donasi;

use App\Models\Pembayaran;
use App\Services\Analytics\AnalyticsReport;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $settlementQuery = Donasi::whereHas('pembayaran', fn($q) => $q->where('transaction_status', 'settlement'));

        // Statistik pembayaran dihitung dari tabel pembayaran agar setiap
        // transaksi hanya dihitung satu kali dan status pending tidak masuk
        // ke denominator tingkat keberhasilan.
        $settlementTransaksi = Pembayaran::where('transaction_status', 'settlement')->count();
        $pendingTransaksi = Pembayaran::where('transaction_status', 'pending')->count();
        $failedTransaksi = Pembayaran::whereIn('transaction_status', ['failed', 'expired', 'expire'])->count();
        $totalFinalizedTransaksi = Pembayaran::whereIn('transaction_status', [
            'settlement', 'failed', 'expired', 'expire',
        ])->count();

        $paymentSuccessRate = $totalFinalizedTransaksi > 0
            ? round(($settlementTransaksi / $totalFinalizedTransaksi) * 100, 1)
            : 0;

        // Analytics periode (7/30/90/365 hari). Statistik all-time di bawah tetap dipertahankan apa adanya.
        $analytics = (new AnalyticsReport(AnalyticsReport::normalizeDays($request->query('range', 30))))->build();

        // Aktivitas terbaru: 8 transaksi terakhir (eager load, tanpa data pribadi donatur).
        $recentPayments = Pembayaran::with('donasi.campaign:id,judul')
            ->latest('updated_at')->limit(8)->get();

        $view = view('admin.dashboard', [
            'recentPayments'        => $recentPayments,
            // Hanya kolom yang ditampilkan di tabel user dashboard (read-only).
            'latestUsers'           => User::query()->latest()->latest('id')->limit(5)
                ->get(['id', 'name', 'email', 'role', 'email_verified_at', 'created_at']),
            'analytics'             => $analytics,
            'activeCampaigns'       => Campaign::where('is_active', true)
                ->where('publication_status', 'published')
                ->where('approval_status', 'approved')->count(),
            'totalCampaign'         => Campaign::count(),
            'totalPenggalangDana'   => Penggalang_Dana::count(),
            'totalUser'             => User::where('role', 'user')->count(),
            'totalAdmin'            => User::where('role', 'admin')->count(),
            'totalFundraiser'       => Campaign_Fundraiser::where('status', 'active')->count(),
            'totalBerita'           => Berita::count(),
            'totalKomentar'         => Komentar::count(),
            'totalFilter'           => Filter::count(),
            'totalTransaksi'        => Donasi::count(),
            'settlementTransaksi'   => $settlementTransaksi,
            'pendingTransaksi'      => $pendingTransaksi,
            'failedTransaksi'       => $failedTransaksi,
            'paymentSuccessRate'    => $paymentSuccessRate,
            'totalFinalizedTransaksi' => $totalFinalizedTransaksi,
            'totalSettlementAmount' => (clone $settlementQuery)->sum('nominal'),
        ]);

        // Composer badge sidebar baru berjalan saat layout dirender (setelah konten), jadi panel
        // "Perlu tindakan" memakai composer yang sama agar sumber & definisi hitungannya identik.
        app(\App\View\Composers\AdminNotificationComposer::class)->compose($view);

        return $view;
    }
}

