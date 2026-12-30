<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Campaign_Fundraiser;
use App\Models\Donasi;
use Illuminate\Support\Facades\Auth;

class FundraiserDashboardController extends Controller
{
    public function index()
    {
        $fundraisers = Campaign_Fundraiser::with([
            'campaign',
            'donasis' => fn ($q) => $q->whereHas('pembayaran', fn ($p) => $p->where('transaction_status', 'settlement')),
        ])->where('user_id', Auth::id())->where('status', 'active')->get();

        $donations = $fundraisers->flatMap->donasis;
        $campaignIds = $fundraisers->pluck('campaign_id')->unique()->values();

        // Total donasi seluruh sumber pada campaign yang diikuti fundraiser (settlement only).
        $allCampaignDonations = Donasi::whereIn('campaign_id', $campaignIds)
            ->whereHas('pembayaran', fn ($q) => $q->where('transaction_status', 'settlement'));

        $totalDonasiSemua = (clone $allCampaignDonations)->sum('nominal');
        $donasiBulanIni = (clone $allCampaignDonations)
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('nominal');

        return view('pages.fundraiser-dashboard', [
            'fundraisers' => $fundraisers,
            'totalDonatur' => $donations->count(),
            'totalDonasi' => $donations->sum('nominal'),
            'totalDonasiSemua' => $totalDonasiSemua,
            'donasiBulanIni' => $donasiBulanIni,
            'totalCampaign' => $fundraisers->pluck('campaign_id')->unique()->count(),
        ]);
    }
}
