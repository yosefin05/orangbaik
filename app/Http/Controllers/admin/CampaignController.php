<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Campaign_Update;
use App\Models\Campaign_Fundraiser;
use App\Models\Campaign_Fundraiser_Alias;
use App\Models\Campaign_Url_Alias;
use App\Support\FilterInput;
use App\Support\SimpleXlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CampaignController extends Controller
{
    public function customUrls()
    {
        $campaigns = Campaign::query()->latest()->paginate(20);
        return view('admin.campaign.custom-url', compact('campaigns'));
    }

    public function updateCustomUrl(Request $request, Campaign $campaign)
    {
        $request->merge([
            'custom_slug' => $request->filled('custom_slug') ? Str::slug($request->custom_slug) : null,
        ]);
        $validated = $request->validate([
            'custom_slug' => Campaign::customSlugRules($campaign->id),
        ]);
        if ($campaign->custom_slug && $campaign->custom_slug !== ($validated['custom_slug'] ?? null)) {
            Campaign_Url_Alias::firstOrCreate([
                'campaign_id' => $campaign->id,
                'custom_slug' => $campaign->custom_slug,
            ]);
        }
        $campaign->update(['custom_slug' => $validated['custom_slug'] ?? null]);
        return back()->with('success', 'Custom URL campaign berhasil diperbarui.');
    }

    public function destroyCustomUrl(Campaign $campaign)
    {
        if ($campaign->custom_slug) {
            Campaign_Url_Alias::firstOrCreate([
                'campaign_id' => $campaign->id,
                'custom_slug' => $campaign->custom_slug,
            ]);
        }
        $campaign->update(['custom_slug' => null]);
        return back()->with('success', 'Custom URL dihapus. Campaign kembali menggunakan URL otomatis.');
    }

    public function fundraisers(Request $request)
    {
        $query = $this->fundraiserListQuery($request);

        $stats = [
            'total' => Campaign_Fundraiser::count(),
            'active' => Campaign_Fundraiser::where('status', 'active')->count(),
            'inactive' => Campaign_Fundraiser::where('status', 'inactive')->count(),
            'campaigns' => Campaign_Fundraiser::distinct('campaign_id')->count('campaign_id'),
        ];

        $fundraisers = $query->latest()->paginate(20)->withQueryString();
        $fundraisers->each(fn ($fundraiser) => $this->addSettlementSummary($fundraiser));

        $campaignOptions = Campaign::query()->orderBy('judul')->get(['id', 'judul']);

        return view('admin.fundraiser.index', compact('fundraisers', 'stats', 'campaignOptions'));
    }

    public function exportFundraisers(Request $request)
    {
        $rows = [[
            'Nama Fundraiser', 'Email', 'Campaign', 'Status', 'Bergabung', 'Kode Referral',
            'Donasi Settlement', 'Donatur Unik', 'Total Settlement (Rp)', 'Link Referral',
            'Alias Pendek', 'Link Pendek',
        ]];

        foreach ($this->fundraiserListQuery($request)->latest()->get() as $fundraiser) {
            $this->addSettlementSummary($fundraiser);
            $rows[] = [
                $fundraiser->user?->name ?? 'User tidak ditemukan',
                $fundraiser->user?->email ?? '-',
                $fundraiser->campaign?->judul ?? 'Campaign tidak ditemukan',
                $fundraiser->status === 'active' ? 'Aktif' : 'Nonaktif',
                $fundraiser->created_at?->format('Y-m-d') ?? '-',
                $fundraiser->referral_code,
                $fundraiser->admin_settled_count,
                $fundraiser->admin_unique_donors,
                $fundraiser->admin_settled_total,
                $fundraiser->referral_url,
                $fundraiser->short_alias ?: '-',
                $fundraiser->short_referral_url ?: '-',
            ];
        }

        $xlsx = SimpleXlsx::build($rows, 'Data Fundraiser');

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="fundraiser_orangbaik_' . date('Y-m-d_His') . '.xlsx"',
            'Content-Length' => (string) strlen($xlsx),
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /** Filter yang sama untuk daftar di layar dan file export. */
    private function fundraiserListQuery(Request $request)
    {
        $query = Campaign_Fundraiser::query()
            ->with(['user', 'campaign'])
            ->with(['donasis' => function ($donations) {
                $donations->whereHas('pembayaran', function ($payment) {
                    $payment->where('transaction_status', 'settlement');
                })->with('pembayaran');
            }]);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($builder) use ($search) {
                $builder->where('referral_code', 'like', '%' . $search . '%')
                    ->orWhere('alias', 'like', '%' . $search . '%')
                    ->orWhere('short_alias', 'like', '%' . $search . '%')
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', '%' . $search . '%'))
                    ->orWhereHas('campaign', fn ($campaign) => $campaign->where('judul', 'like', '%' . $search . '%'));
            });
        }

        if ($statuses = array_intersect(FilterInput::values($request, 'status'), ['active', 'inactive'])) {
            $query->whereIn('status', $statuses);
        }

        if ($campaignIds = FilterInput::values($request, 'campaign_id')) {
            $query->whereIn('campaign_id', array_map('intval', $campaignIds));
        }

        return $query;
    }

    private function addSettlementSummary(Campaign_Fundraiser $fundraiser): void
    {
        $fundraiser->setAttribute('admin_settled_count', $fundraiser->donasis->count());
        $fundraiser->setAttribute('admin_unique_donors', Campaign::countUniqueSettlementDonors($fundraiser->donasis));
        $fundraiser->setAttribute('admin_settled_total', (int) $fundraiser->donasis->sum('nominal'));
    }

    public function destroyFundraiser(Campaign_Fundraiser $fundraiser)
    {
        $donationCount = $fundraiser->donasis()->count();

        DB::transaction(function () use ($fundraiser): void {
            // The fundraiser foreign key on donations is nullable with nullOnDelete:
            // donation and payment records remain intact after fundraiser removal.
            $fundraiser->delete();
        });

        $message = $donationCount > 0
            ? "Fundraiser dihapus. {$donationCount} data donasi dan pembayaran tetap tersimpan; atribusi fundraiser pada donasi tersebut dilepas."
            : 'Fundraiser berhasil dihapus.';

        return redirect($this->returnTo(request(), route('admin.fundraiser.index')))->with('success', $message);
    }

    public function updateFundraiserStatus(Request $request, Campaign_Fundraiser $fundraiser)
    {
        $validated = $request->validate([
            'status' => 'required|in:active,inactive',
        ]);

        $fundraiser->update(['status' => $validated['status']]);

        return back()->with('success', 'Status fundraiser berhasil diperbarui.');
    }

    public function updateFundraiserAlias(Request $request, Campaign_Fundraiser $fundraiser)
    {
        $request->merge([
            'short_alias' => $request->filled('short_alias')
                ? Str::slug($request->input('short_alias'))
                : null,
        ]);

        $validated = $request->validate([
            'short_alias' => Campaign_Fundraiser::shortAliasRules($fundraiser->id),
        ]);

        $shortAlias = $validated['short_alias'] ?? null;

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

        return back()->with('success', 'Alias pendek fundraiser berhasil diperbarui.');
    }

    public function index(Request $request)
    {
        $now = now();

        $stats = [
            'active' => Campaign::where('is_active', true)
                ->where('tanggal_mulai', '<=', $now)
                ->where(function ($query) use ($now) {
                    $query->whereNull('tanggal_berakhir')
                        ->orWhere('tanggal_berakhir', '>=', $now);
                })
                ->where(function ($query) {
                    $query->where('campaign_type', 'regular')
                        ->orWhere('approval_status', 'approved');
                })
                ->count(),
            'pending' => Campaign::whereIn('campaign_type', ['emergency', 'sustainable'])
                ->where('approval_status', 'pending')
                ->count(),
            'expired' => Campaign::whereNotNull('tanggal_berakhir')
                ->where('tanggal_berakhir', '<', $now)
                ->count(),
            'rejected' => Campaign::where('approval_status', 'rejected')->count(),
        ];

        $query = Campaign::with([
            'kategori',
            'penggalangDana',
            'campaignFilter',
            'campaignUpdates',
        ]);

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($builder) use ($search) {
                $builder->where('judul', 'like', '%' . $search . '%')
                    ->orWhereHas('penggalangDana', function ($relation) use ($search) {
                        $relation->where('nama_penggalang', 'like', '%' . $search . '%');
                    });
            });
        }

        if ($types = array_intersect(FilterInput::values($request, 'type'), ['regular', 'emergency', 'sustainable'])) {
            $query->whereIn('campaign_type', $types);
        }

        // Beberapa status dicentang = campaign yang cocok dengan salah satunya.
        $statuses = array_intersect(
            FilterInput::values($request, 'status'),
            ['active', 'pending', 'expired', 'rejected', 'upcoming', 'inactive']
        );

        if ($statuses) {
            $query->where(function ($any) use ($statuses, $now) {
                foreach ($statuses as $status) {
                    $any->orWhere(function ($group) use ($status, $now) {
                    switch ($status) {
                        case 'active':
                            $group->where('is_active', true)
                                ->where('tanggal_mulai', '<=', $now)
                                ->where(function ($builder) use ($now) {
                                    $builder->whereNull('tanggal_berakhir')
                                        ->orWhere('tanggal_berakhir', '>=', $now);
                                })
                                ->where(function ($builder) {
                                    $builder->where('campaign_type', 'regular')
                                        ->orWhere('approval_status', 'approved');
                                });
                            break;
                        case 'pending':
                            $group->whereIn('campaign_type', ['emergency', 'sustainable'])
                                ->where('approval_status', 'pending');
                            break;
                        case 'expired':
                            $group->whereNotNull('tanggal_berakhir')
                                ->where('tanggal_berakhir', '<', $now);
                            break;
                        case 'rejected':
                            $group->where('approval_status', 'rejected');
                            break;
                        case 'upcoming':
                            $group->where('tanggal_mulai', '>', $now);
                            break;
                        case 'inactive':
                            $group->where('is_active', false)
                                ->where(function ($builder) {
                                    $builder->whereNull('tanggal_berakhir')
                                        ->orWhere('tanggal_berakhir', '>=', now());
                                })
                                ->where(function ($builder) {
                                    $builder->whereNull('approval_status')
                                        ->orWhereNotIn('approval_status', ['pending', 'rejected']);
                                });
                            break;
                    }
                    });
                }
            });
        }

        $campaign = $query->latest()->paginate(15)->withQueryString();

        return view('admin.campaign.index', compact('campaign', 'stats'));
    }

    public function show(Campaign $campaign)
    {
        $campaign->load([
            'kategori',
            'penggalangDana',
            'campaignFilter.filter',
            'campaignUpdates.user',
            'campaignFundraisers.user',
            'campaignFundraisers.campaign',
            'campaignFundraisers.donasis.pembayaran',
            'packages',
            'verifier',
            'approvedBy'
        ]);

        // Hitung performa referral hanya dari pembayaran yang benar-benar settlement.
        // Donasi sudah di-eager-load agar tidak memicu query berulang per baris.
        $fundraiserDonations = collect();
        foreach ($campaign->campaignFundraisers as $fundraiser) {
            $settledDonations = $fundraiser->donasis
                ->filter(fn ($donasi) => $donasi->pembayaran?->transaction_status === 'settlement')
                ->values();

            $fundraiserDonations = $fundraiserDonations->concat($settledDonations);

            $fundraiser->setAttribute('admin_settled_donation_count', $settledDonations->count());
            $fundraiser->setAttribute(
                'admin_unique_donor_count',
                Campaign::countUniqueSettlementDonors($settledDonations)
            );
            $fundraiser->setAttribute('admin_settled_total', (int) $settledDonations->sum('nominal'));
        }

        $fundraiserStats = [
            'total' => $campaign->campaignFundraisers->count(),
            'active' => $campaign->campaignFundraisers->where('status', 'active')->count(),
            'unique_donors' => Campaign::countUniqueSettlementDonors($fundraiserDonations),
            'settled_total' => (int) $fundraiserDonations->sum('nominal'),
        ];

        $campaign->updateActiveStatus();

        $draftUpdates = Campaign_Update::where('campaign_id', $campaign->id)
            ->where('status', 'draft')
            ->with('user')
            ->latest()
            ->get();

        return view(
            'admin.campaign.show',
            compact('campaign', 'fundraiserStats', 'draftUpdates')
        );
    }

    public function emergencyApprovals()
    {
        $pendingCampaigns = Campaign::whereIn('campaign_type', ['emergency', 'sustainable'])
            ->where('approval_status', 'pending')
            ->with(['penggalangDana', 'kategori'])
            ->latest()
            ->get();

        return view('admin.campaign.emergency-approval', compact('pendingCampaigns'));
    }

    // untuk approve campaign emergency/sustainable
    public function approve(Campaign $campaign)
    {
        // Check if campaign needs approval
        if (!in_array($campaign->campaign_type, ['emergency', 'sustainable'])) {
            return back()->with('error', 'Campaign ini tidak membutuhkan approval.');
        }

        if ($campaign->approval_status === 'approved') {
            return back()->with('error', 'Campaign ini sudah disetujui.');
        }

        $campaign->update([
            'approval_status' => 'approved',
            'approved_at' => now(),
            'approved_by' => auth()->id(),
        ]);
        $campaign->updateActiveStatus();

        return back()->with('success', 'Campaign berhasil disetujui.');
    }

    // reject campaign emergency/sustainable
    public function reject(Request $request, Campaign $campaign)
    {
        $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        if (!in_array($campaign->campaign_type, ['emergency', 'sustainable'])) {
            return back()->with('error', 'Campaign ini tidak membutuhkan approval.');
        }

        $campaign->update([
            'approval_status' => 'rejected',
            'rejection_reason' => $request->rejection_reason,
            'approved_at' => null,
            'approved_by' => null,
            'is_active' => false,
        ]);

        return back()->with('success', 'Campaign berhasil ditolak.');
    }

    // unapprove campaign emergency/sustainable
    public function unapprove(Campaign $campaign)
    {
        if (!in_array($campaign->campaign_type, ['emergency', 'sustainable'])) {
            return back()->with('error', 'Campaign ini tidak membutuhkan approval.');
        }

        $campaign->update([
            'approval_status' => 'pending',
            'approved_at' => null,
            'approved_by' => null,
            'is_active' => false,
        ]);

        return back()->with('success', 'Approval campaign berhasil dibatalkan.');
    }

    /**
     * Mengatur campaign yang tampil di hero beranda.
     * Maksimal lima campaign dan hanya campaign yang layak tayang.
     */
    public function updateHeroFeature(Request $request, Campaign $campaign)
    {
        $featured = $request->boolean('is_featured_hero');

        if ($featured) {
            $now = now();
            $eligible = $campaign->publication_status === 'published'
                && $campaign->is_active
                && $campaign->tanggal_mulai <= $now
                && (!$campaign->tanggal_berakhir || $campaign->tanggal_berakhir >= $now)
                && ($campaign->campaign_type === 'regular' || $campaign->approval_status === 'approved');

            if (!$eligible) {
                return back()->with('error', 'Hanya campaign aktif dan telah disetujui yang dapat ditampilkan di hero.');
            }

            if (!$campaign->is_featured_hero && Campaign::where('is_featured_hero', true)->count() >= 5) {
                return back()->with('error', 'Maksimal 5 campaign dapat ditampilkan di hero. Nonaktifkan pilihan lain terlebih dahulu.');
            }
        }

        $campaign->update(['is_featured_hero' => $featured]);

        return back()->with('success', $featured
            ? 'Campaign berhasil ditambahkan ke hero beranda.'
            : 'Campaign dihapus dari pilihan hero beranda.');
    }

    public function destroy(Campaign $campaign)
    {
        // Jangan menghapus campaign yang sudah memiliki transaksi donasi.
        // Riwayat pembayaran dan atribusi referral harus tetap utuh.
        if ($campaign->donasi()->exists()) {
            return back()->with(
                'error',
                'Campaign tidak dapat dihapus karena sudah memiliki riwayat donasi. Nonaktifkan campaign jika tidak ingin menerima donasi baru.'
            );
        }

        $campaign->delete();

        return back()->with('success', 'Campaign berhasil dihapus.');
    }
}
