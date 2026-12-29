<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Campaign_Url_Alias;
use App\Models\Campaign_Filter;
use App\Models\Campaign_Package;
use App\Models\Filter;
use App\Models\Kategori;
use App\Models\Penggalang_Dana;
use App\Models\Donasi;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class CampaignController extends Controller
{

    public function index(Request $request)
    {
        $now = Carbon::now();
        $filters = Filter::all();
        $kategori = Kategori::all();

        $query = Campaign::with(['penggalangDana', 'donasi.pembayaran', 'kategori', 'filter'])
            ->where('publication_status', 'published')
            ->where('is_active', true)
            ->where('tanggal_mulai', '<=', $now)
            ->where(function ($query) use ($now) {
                $query->whereNull('tanggal_berakhir')
                    ->orWhereDate('tanggal_berakhir', '>=', $now->toDateString());
            })
            ->where(function ($q) {
                $q->where('campaign_type', 'regular')
                    ->orWhere('approval_status', 'approved')
                    ->orWhereNull('approval_status');
            });

        // Pencarian menerima nama parameter dari header lama maupun halaman donasi.
        $keyword = trim((string) $request->input('q', $request->input('search', '')));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('judul', 'like', '%' . $keyword . '%')
                    ->orWhereHas('penggalangDana', fn ($penggalang) =>
                        $penggalang->where('nama_penggalang', 'like', '%' . $keyword . '%'));
            });
        }

        // Jenis penggalang boleh dipilih lebih dari satu (jenis[]). Nilai tunggal
        // (?jenis=, ?jenis_penggalang=) tetap didukung agar tautan lama berlaku.
        $jenis = collect((array) $request->input('jenis', $request->input('jenis_penggalang', [])))
            ->filter(fn ($value) => is_string($value) && array_key_exists($value, \App\Models\Penggalang_Dana::getCategoryLabels()))
            ->unique()
            ->values()
            ->all();

        if ($jenis !== []) {
            $query->whereHas('penggalangDana', fn ($q) => $q->whereIn('jenis_penggalang', $jenis));
        }

        // Filter checkbox multi-pilihan: buang ID tidak valid dan duplikat.
        $filterIds = collect((array) $request->input('filter_ids', []))
            ->filter(fn ($id) => filter_var($id, FILTER_VALIDATE_INT) !== false && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($filterIds !== []) {
            $query->whereHas('filter', function ($q) use ($filterIds) {
                $q->whereIn('filter.id', $filterIds);
            });
        }

        // Kategori memakai slug (ID tetap didukung untuk tautan lama) dan boleh
        // lebih dari satu (kategori[]). Antar kategori digabung dengan OR.
        $kategoriValues = collect((array) $request->input('kategori', []))
            ->filter(fn ($value) => is_scalar($value))
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn ($value) => $value !== '')
            ->unique()
            ->values();

        if ($kategoriValues->isNotEmpty()) {
            $kategoriIds = $kategori
                ->filter(fn ($item) => $kategoriValues->contains((string) $item->slug)
                    || $kategoriValues->contains((string) $item->id))
                ->pluck('id');

            // Nilai yang tidak dikenal menghasilkan daftar kosong, bukan semua campaign.
            $query->whereIn('kategori_id', $kategoriIds->all());
        }

        // Pertahankan filter asal profil penggalang yang sebelumnya hanya dibawa di URL.
        if ($request->filled('penggalang_id') && filter_var($request->input('penggalang_id'), FILTER_VALIDATE_INT) !== false) {
            $query->where('penggalang_dana_id', (int) $request->input('penggalang_id'));
        }

        // Samakan jumlah dan urutan campaign dengan section Home.
        $darurat = (clone $query)
            ->where('campaign_type', 'emergency')
            ->where('approval_status', 'approved')
            ->latest()
            ->take(12)
            ->get();

        $pemberdayaan = (clone $query)
            ->where('campaign_type', 'sustainable')
            ->where('approval_status', 'approved')
            ->latest()
            ->take(12)
            ->get();

        $campaignTerbaru = (clone $query)->latest()->take(2)->get();
        $campaignAktif = (clone $query)->latest()->get();

        $campaigns = (clone $query)
            ->where('campaign_type', 'regular')
            ->latest()
            ->paginate(12)
            ->withQueryString()
            ->fragment('campaign-lainnya');

        $selectedJenis = $jenis;
        $selectedFilterIds = $filterIds;

        return view('pages.donasi', compact(
            'filters',
            'kategori',
            'darurat',
            'pemberdayaan',
            'campaignTerbaru',
            'campaignAktif',
            'campaigns',
            'selectedJenis',
            'kategoriValues',
            'selectedFilterIds'
        ));
    }

    public function create()
    {
        $isAdmin = auth()->user()->isAdmin();
        $penggalangs = collect();

        if ($isAdmin) {
            $penggalangs = Penggalang_Dana::where('status', 'approved')
                ->orderBy('nama_penggalang')
                ->get(['id', 'nama_penggalang']);
        } else {
            $penggalang = auth()->user()->penggalangDana;
            if (!$penggalang || $penggalang->status !== 'approved') {
                return redirect()->route('profile.user')->with('warning', 'Profil Penggalang Dana harus disetujui sebelum membuat campaign.');
            }
        }

        $kategori = Kategori::all();
        $filter = Filter::all();
        $today = date('Y-m-d');

        return view('pages.campaign.create', compact('kategori', 'filter', 'today', 'penggalangs'));
    }

    /**
     * Menyimpan campaign
     */
    public function store(Request $request)
    {
        $isDraft = $request->input('action') === 'draft';
        $isAdmin = auth()->user()->isAdmin();
        if ($isAdmin) {
            $request->validate([
                'penggalang_dana_id' => 'required|exists:penggalang_dana,id',
            ]);
            $penggalang = Penggalang_Dana::where('status', 'approved')
                ->findOrFail($request->integer('penggalang_dana_id'));
        } else {
            $penggalang = auth()->user()->penggalangDana;
            if (!$penggalang || $penggalang->status !== 'approved') {
                return redirect()->route('profile.user')->with('warning', 'Profil Penggalang Dana harus disetujui sebelum membuat campaign.');
            }
        }

        // Normalize shared Create/Edit field names before validation.
        $request->merge([
            'judul_campaign' => $request->input('judul', $request->input('judul_campaign')),
            'deskripsi_campaign' => $request->input('deskripsi', $request->input('deskripsi_campaign')),
            'tanggal_akhir' => $request->input('tanggal_berakhir', $request->input('tanggal_akhir')),
            'enable_donatur_name' => $request->boolean('enable_nama_donatur') || $request->boolean('enable_donatur_name'),
        ]);

        // Clean money inputs before validation
        $request->merge([
            'custom_slug' => $this->normalizeCustomSlug($request->input('custom_slug')),
            'target_donasi' => $this->cleanMoney($request->target_donasi),
            'minimal_donasi' => $this->cleanMoney($request->minimal_donasi),
        ]);

        // Clean packages nominal
        if ($request->has('packages')) {
            $packages = $request->packages;
            foreach ($packages as $key => $package) {
                if (isset($package['nominal'])) {
                    $packages[$key]['nominal'] = $this->cleanMoney($package['nominal']);
                }
            }
            $request->merge(['packages' => $packages]);
        }

        $request->validate([
            'thumbnail' => ($isDraft ? 'nullable' : 'required') . '|image|mimes:jpg,jpeg,png,webp|max:2048',
            'judul_campaign' => 'required|string|max:255',
            'deskripsi_campaign' => ($isDraft ? 'nullable' : 'required') . '|string',
            'tanggal_mulai' => ($isDraft ? 'nullable' : 'required') . '|date',
            'tanggal_akhir' => $isDraft ? 'nullable|date' : 'nullable|date|after_or_equal:tanggal_mulai',
            'target_donasi' => ($isDraft ? 'nullable' : 'required') . '|numeric|min:1',
            'minimal_donasi' => 'nullable|numeric|min:0',
            'kategori_id' => ($isDraft ? 'nullable' : 'required') . '|exists:kategori,id',
            'campaign_type' => ($isDraft ? 'nullable' : 'required') . '|in:regular,emergency,sustainable',
            'enable_nama_pekurban' => 'sometimes|boolean',
            'filter' => ($isDraft ? 'nullable|array|max:4' : 'required|array|min:1|max:4'),
            'filter.*' => 'exists:filter,id',
            'packages' => 'nullable|array',
            'packages.*.title' => 'nullable|string|max:255',
            'packages.*.description' => 'nullable|string',
            'packages.*.nominal' => 'nullable|numeric|min:0',
            'packages.*.image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'custom_slug' => Campaign::customSlugRules(),
        ]);

        DB::beginTransaction();

        try {
            // Upload thumbnail
            $thumbnail = $request->hasFile('thumbnail')
                ? $request->file('thumbnail')->store('campaign/thumbnail', 'public')
                : null;
            if ($request->hasFile('thumbnail') && !$thumbnail) {
                throw ValidationException::withMessages([
                    'thumbnail' => 'Thumbnail gagal diunggah. Silakan coba lagi.',
                ]);
            }

            // Campaign tanpa tanggal akhir diperlakukan sebagai sustainable.
            $campaignType = $request->tanggal_akhir && $request->campaign_type
                ? $request->campaign_type
                : 'sustainable';
            $approvalStatus = in_array($campaignType, ['emergency', 'sustainable']) ? 'pending' : 'approved';

            // Siapkan custom_slug
            $customSlug = $request->custom_slug ?: null;

            // Set minimal donasi ke 5000 jika tidak diisi
            $minimalDonasi = $request->minimal_donasi ?: 5000;


            $deskripsiCampaign = $this->processImages(($request->input('deskripsi_campaign') ?? ''));
            // Simpan Campaign
            $campaign = Campaign::create([
                'thumbnail' => $thumbnail,
                'judul' => $request->judul_campaign,
                'slug' => Str::slug($request->judul_campaign) . '-' . time(),
                'deskripsi' => RichText::clean($deskripsiCampaign),
                'tanggal_mulai' => $request->tanggal_mulai ?: null,
                'tanggal_berakhir' => $request->tanggal_akhir,
                'target_donasi' => $request->target_donasi ?: null,
                'minimal_donasi' => $minimalDonasi,
                'kategori_id' => $request->kategori_id ?: null,
                'campaign_type' => $campaignType,
                'approval_status' => $approvalStatus,
                'publication_status' => $isDraft ? 'draft' : 'published',
                'penggalang_dana_id' => $penggalang->id,
                'is_active' => !$isDraft,
                'enable_quantity' => $request->boolean('enable_quantity'),
                'default_quantity' => max(1, min(99, (int) $request->input('default_quantity', 1))),
                'enable_nama_donatur' => $request->boolean('enable_donatur_name'),
                'enable_nama_pekurban' => $request->boolean('enable_nama_pekurban'),
                'enable_custom_nominal' => $request->boolean('enable_custom_nominal'),
                'custom_slug' => $customSlug,
            ]);

            // Simpan Filter
            foreach (($request->input('filter') ?? []) as $filter) {
                Campaign_Filter::create([
                    'campaign_id' => $campaign->id,
                    'filter_id' => $filter,
                ]);
            }

            // Simpan Package - HANYA JIKA ADA DAN NOMINAL > 0
            if ($request->has('packages') && is_array($request->packages)) {
                foreach ($request->packages as $package) {
                    // CEK: hanya simpan jika nominal ada dan > 0
                    if (isset($package['nominal']) && $package['nominal'] > 0) {
                        $gambar = null;

                        if (isset($package['image']) && $package['image'] instanceof \Illuminate\Http\UploadedFile) {
                            $gambar = $package['image']->store('campaign/package', 'public');
                            if (!$gambar) {
                                throw ValidationException::withMessages([
                                    'packages' => 'Gambar package gagal diunggah. Silakan coba lagi.',
                                ]);
                            }
                        }

                        Campaign_Package::create([
                            'campaign_id' => $campaign->id,
                            'judul' => $package['title'] ?? 'Package',
                            'deskripsi' => $package['description'] ?? null,
                            'nominal' => $package['nominal'],
                            'gambar' => $gambar,
                        ]);
                    }
                }
            }

            DB::commit();

            $message = $isDraft
                ? 'Draft campaign berhasil disimpan.'
                : ($campaign->approval_status === 'pending'
                    ? 'Campaign berhasil dibuat dan menunggu persetujuan admin untuk tampil di section Darurat/Berkelanjutan'
                    : 'Campaign berhasil dibuat.');

            // Halaman publik hanya bisa dibuka jika campaign lolos filter di show().
            $tampilPublik = $campaign->publication_status === 'published'
                && $campaign->is_active
                && ($campaign->campaign_type === 'regular'
                    || in_array($campaign->approval_status, ['approved', null], true));

            return redirect($isDraft
                ? route('campaign.edit', $campaign)
                : ($tampilPublik ? $campaign->public_url : route('penggalang.dashboard')))
                ->with('success', $message);

        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Campaign creation failed.', [
                'user_id' => auth()->id(),
                'exception_class' => get_class($e),
            ]);

            return back()
                ->withInput()
                ->with('error', 'Terjadi kesalahan saat membuat campaign. Silakan coba lagi atau hubungi admin.');
        }
    }

    /**
     * Clean money string to numeric
     */
    private function cleanMoney($value)
    {
        if (is_null($value)) {
            return null;
        }
        return preg_replace('/[^0-9]/', '', $value);
    }

    /**
     * Keep the user-provided custom URL aligned with the public URL format.
     * Validation then rejects spaces, underscores, uppercase, and other
     * characters instead of silently converting them into another URL.
     */
    private function normalizeCustomSlug($value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        return Str::lower(trim((string) $value));
    }

    /**
     * Menampilkan campaign – cari berdasarkan slug ATAU custom_slug
     */
    public function show($slug)
    {
        // ============================================================
        // 1. AMBIL DATA CAMPAIGN
        // ============================================================
        $campaign = Campaign::with([
            'penggalangDana',
            'donasi' => function ($query) {
                // HANYA donasi dengan pembayaran SETTLEMENT
                $query->whereHas('pembayaran', function ($q) {
                    $q->where('transaction_status', 'settlement');
                });
            },
            'donasi.user',
            'donasi.pembayaran',
            'campaignFundraisers' => function ($query) {
                $query->where('status', 'active')
                    ->with([
                        'user',
                        'donasis' => function ($donasiQuery) {
                            $donasiQuery
                                ->whereHas('pembayaran', fn ($paymentQuery) => $paymentQuery->where('transaction_status', 'settlement'))
                                ->with('pembayaran');
                        },
                    ]);
            },
            'campaignUpdates',
            'kategori',
            'filter'
        ])
            ->where('publication_status', 'published')
            ->where('is_active', true)
            // Direct URLs must enforce the same approval gate as public listings.
            ->where(function ($query) {
                $query->where('campaign_type', 'regular')
                    ->orWhere('approval_status', 'approved')
                    ->orWhereNull('approval_status');
            })
            ->where(function ($query) use ($slug) {
                $query->where('slug', $slug)
                    ->orWhere('custom_slug', $slug);
            })
            ->firstOrFail();

        if ($campaign->custom_slug === $slug && request()->is('campaign/*')) {
            return redirect($campaign->public_url, 301);
        }

        // ============================================================
        // 2. HITUNG TOTAL TERKUMPUL & DONATUR
        // ============================================================
        $totalTerkumpul = $campaign->donasi->sum('nominal');
        $totalDonatur = Campaign::countSettlementDonationActions($campaign->donasi);

        // Tambahkan ke object campaign
        $campaign->terkumpul = $totalTerkumpul;
        $campaign->donasi_count = $totalDonatur;

        // Hanya fundraiser aktif milik campaign ini yang ditampilkan.
        // Relasi donasis sudah dibatasi ke pembayaran settlement pada eager load.
        $fundraiserStats = $campaign->campaignFundraisers
            ->map(function ($fundraiser) {
                $settledDonations = $fundraiser->donasis;

                return [
                    'name' => $fundraiser->user?->name ?: 'Fundraiser',
                    'donor_count' => Campaign::countSettlementDonationActions($settledDonations),
                    'total_amount' => (int) $settledDonations->sum('nominal'),
                ];
            })
            ->filter(fn ($fundraiser) => $fundraiser['total_amount'] > 0)
            ->sortByDesc('total_amount')
            ->take(3)
            ->values();

        // ============================================================
        // 3. AMBIL PESAN DOA (HANYA SETTLEMENT + ADA PESAN)
        // Tampilkan empat doa terbaru di halaman; daftar lengkap dimuat
        // melalui endpoint modal dengan cursor pagination.
        // ============================================================
        $totalPesanDoa = Donasi::query()
            ->where('campaign_id', $campaign->id)
            ->whereHas('pembayaran', function ($q) {
                $q->where('transaction_status', 'settlement');
            })
            ->whereNotNull('pesan_doa')
            ->where('pesan_doa', '!=', '')
            ->count();

        $pesanDoa = Donasi::with(['user', 'pembayaran'])
            ->where('campaign_id', $campaign->id)
            ->whereHas('pembayaran', function ($q) {
                $q->where('transaction_status', 'settlement');
            })
            ->whereNotNull('pesan_doa')
            ->where('pesan_doa', '!=', '')
            ->latest()
            ->take(4)
            ->get();

        // Hitung like doa dan status like pengunjung tanpa mengekspos identitas.
        $visitorKey = $this->doaVisitorKey();
        $doaIds = $pesanDoa->pluck('id');
        $likeCounts = $doaIds->isEmpty()
            ? collect()
            : DB::table('donasi_doa_likes')
                ->whereIn('donasi_id', $doaIds)
                ->select('donasi_id')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('donasi_id')
                ->pluck('total', 'donasi_id');
        $likedDoaIds = $doaIds->isEmpty()
            ? collect()
            : DB::table('donasi_doa_likes')
                ->whereIn('donasi_id', $doaIds)
                ->where('visitor_key', $visitorKey)
                ->pluck('donasi_id');

        foreach ($pesanDoa as $doa) {
            $doa->setAttribute('likes_count', (int) ($likeCounts[$doa->id] ?? 0));
            $doa->setAttribute('liked_by_visitor', $likedDoaIds->contains($doa->id));
        }

        // ============================================================
        // 4. CAMPAIGN LAIN UNTUK SIDEBAR (TANPA YANG SEDANG DILIHAT)
        // ============================================================
        $campaignLain = Campaign::with(['penggalangDana'])
            ->where('publication_status', 'published')
            ->where('is_active', true)
            ->where('id', '!=', $campaign->id)
            ->where('tanggal_mulai', '<=', now())
            ->where(function ($query) {
                $query->whereNull('tanggal_berakhir')
                    ->orWhereDate('tanggal_berakhir', '>=', now()->toDateString());
            })
            ->where(function ($query) {
                $query->where('campaign_type', 'regular')
                    ->orWhere('approval_status', 'approved')
                    ->orWhereNull('approval_status');
            })
            ->latest()
            ->take(5)
            ->get();

        // ============================================================
        // 5. HANDLE REFERRAL CODE (jika ada di URL)
        // ============================================================
        if (request()->filled('ref')) {
            $fundraiser = $campaign->fundraisers()
                ->where('referral_code', request('ref'))
                ->where('status', 'active')
                ->first();

            if ($fundraiser) {
                session()->put('campaign_referral.' . $campaign->id, $fundraiser->referral_code);
            }
        }

        // ============================================================
        // 6. CEK APAKAH USER ADALAH FUNDRAISER
        // ============================================================
        if (auth()->check()) {
            $isFundraiser = $campaign->fundraisers()
                ->where('user_id', auth()->id())
                ->where('status', 'active')
                ->exists();

            view()->share('isFundraiser', $isFundraiser);
        }

        // ============================================================
        // 7. RETURN VIEW DENGAN SEMUA DATA
        // ============================================================
        return view('pages.campaign.show', compact(
            'campaign',
            'totalTerkumpul',
            'totalDonatur',
            'pesanDoa',
            'totalPesanDoa',
            'campaignLain',
            'fundraiserStats'
        ));
    }

    /**
     * Toggle like pada doa yang berasal dari donasi settlement.
     */
    public function toggleDoaLike(Request $request, Donasi $donasi)
    {
        $campaign = $donasi->campaign;
        abort_unless(
            $campaign
                && $campaign->publication_status === 'published'
                && $campaign->is_active
                && ($campaign->campaign_type === 'regular'
                    || in_array($campaign->approval_status, ['approved', null], true))
                && $donasi->pesan_doa
                && trim((string) $donasi->pesan_doa) !== ''
                && $donasi->pembayaran?->transaction_status === 'settlement',
            404
        );

        $visitorKey = $this->doaVisitorKey();
        $like = DB::table('donasi_doa_likes')
            ->where('donasi_id', $donasi->id)
            ->where('visitor_key', $visitorKey)
            ->first();

        if ($like) {
            DB::table('donasi_doa_likes')
                ->where('donasi_id', $donasi->id)
                ->where('visitor_key', $visitorKey)
                ->delete();
            $liked = false;
        } else {
            DB::table('donasi_doa_likes')->insertOrIgnore([
                'donasi_id' => $donasi->id,
                'visitor_key' => $visitorKey,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $liked = DB::table('donasi_doa_likes')
                ->where('donasi_id', $donasi->id)
                ->where('visitor_key', $visitorKey)
                ->exists();
        }

        return response()->json([
            'liked' => $liked,
            'count' => DB::table('donasi_doa_likes')
                ->where('donasi_id', $donasi->id)
                ->count(),
        ]);
    }

    /**
     * Memuat donatur settlement secara bertahap untuk modal "Semua Donatur".
     * Respons hanya berisi data yang memang boleh ditampilkan ke publik.
     */
    /**
     * Memuat pesan doa settlement secara bertahap untuk modal "Semua Pesan & Doa".
     */
    public function prayers(Request $request, string $slug)
    {
        $campaign = Campaign::query()
            ->where('publication_status', 'published')
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('campaign_type', 'regular')
                    ->orWhere('approval_status', 'approved')
                    ->orWhereNull('approval_status');
            })
            ->where(function ($query) use ($slug) {
                $query->where('slug', $slug)->orWhere('custom_slug', $slug);
            })
            ->firstOrFail();

        $prayers = Donasi::query()
            ->with('user')
            ->where('campaign_id', $campaign->id)
            ->whereHas('pembayaran', fn ($query) => $query->where('transaction_status', 'settlement'))
            ->whereNotNull('pesan_doa')
            ->where('pesan_doa', '!=', '')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(20, [
                'id', 'campaign_id', 'user_id', 'nama_donatur',
                'pesan_doa', 'is_anonim_doa', 'is_anonim', 'created_at',
            ], 'cursor', $request->query('cursor'));

        $ids = $prayers->getCollection()->pluck('id');
        $visitorKey = $this->doaVisitorKey();
        $likes = $ids->isEmpty() ? collect() : DB::table('donasi_doa_likes')
            ->whereIn('donasi_id', $ids)
            ->select('donasi_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('MAX(CASE WHEN visitor_key = ? THEN 1 ELSE 0 END) as liked_by_visitor', [$visitorKey])
            ->groupBy('donasi_id')
            ->get()
            ->keyBy('donasi_id');

        return response()->json([
            'data' => $prayers->getCollection()->map(function (Donasi $donasi) use ($likes) {
                $anonymous = $donasi->is_anonim_doa || $donasi->is_anonim;
                $like = $likes->get($donasi->id);
                return [
                    'id' => (int) $donasi->id,
                    'name' => $anonymous ? 'Hamba Allah' : ($donasi->nama_donatur ?: ($donasi->user?->name ?? 'Donatur')),
                    'message' => $donasi->pesan_doa,
                    'time' => $donasi->created_at?->diffForHumans(),
                    'likes' => (int) ($like->total ?? 0),
                    'liked' => (bool) ($like->liked_by_visitor ?? false),
                    'like_url' => route('campaign.doa.like', $donasi->id),
                    'csrf' => csrf_token(),
                ];
            })->values(),
            'next_cursor' => $prayers->nextCursor()?->encode(),
        ]);
    }

    public function donors(Request $request, string $slug)
    {
        $campaign = Campaign::query()
            ->where('publication_status', 'published')
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('campaign_type', 'regular')
                    ->orWhere('approval_status', 'approved')
                    ->orWhereNull('approval_status');
            })
            ->where(function ($query) use ($slug) {
                $query->where('slug', $slug)->orWhere('custom_slug', $slug);
            })
            ->firstOrFail();

        $donations = Donasi::query()
            ->with('user')
            ->where('campaign_id', $campaign->id)
            ->whereHas('pembayaran', fn ($query) => $query->where('transaction_status', 'settlement'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(20, [
                'id', 'campaign_id', 'user_id', 'nama_donatur',
                'nominal', 'is_anonim', 'created_at',
            ], 'cursor', $request->query('cursor'));

        return response()->json([
            'data' => $donations->getCollection()->map(fn (Donasi $donasi) => [
                'name' => $donasi->display_name,
                'avatar' => (!$donasi->is_anonim && $donasi->user?->foto_profil)
                    ? asset('storage/' . $donasi->user->foto_profil)
                    : null,
                'time' => $donasi->created_at?->diffForHumans(),
                'nominal' => (int) $donasi->nominal,
            ])->values(),
            'next_cursor' => $donations->nextCursor()?->encode(),
        ]);
    }

    private function doaVisitorKey(): string
    {
        $identity = auth()->check()
            ? 'user:' . auth()->id()
            : 'session:' . request()->session()->getId();

        return hash('sha256', $identity);
    }

    public function edit(Campaign $campaign)
    {
        $penggalang = auth()->user()->penggalangDana;
        $isOwner = $penggalang && (int) $campaign->penggalang_dana_id === (int) $penggalang->id;
        $isAdmin = auth()->user()->isAdmin();

        if (!$isOwner && !$isAdmin) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah campaign ini.');
        }

        $kategori = Kategori::all();
        $filter = Filter::all();

        $campaign->load([
            'packages',
            'filter',
            'kategori'
        ]);

        return view(
            'pages.campaign.edit',
            compact(
                'campaign',
                'kategori',
                'filter'
            )
        );
    }

    public function update(Request $request, Campaign $campaign)
    {
        $isDraft = $request->input('action') === 'draft';
        $penggalang = auth()->user()->penggalangDana;
        $isOwner = $penggalang && (int) $campaign->penggalang_dana_id === (int) $penggalang->id;
        $isAdmin = auth()->user()->isAdmin();

        if (!$isOwner && !$isAdmin) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah campaign ini.');
        }

        // ============================================================
        // CLEAN MONEY INPUTS
        // ============================================================
        $request->merge([
            'custom_slug' => $this->normalizeCustomSlug($request->input('custom_slug')),
            'target_donasi' => $this->cleanMoney($request->target_donasi),
            'minimal_donasi' => $this->cleanMoney($request->minimal_donasi),
        ]);

        if ($request->has('packages') && is_array($request->packages)) {
            $packages = $request->packages;

            foreach ($packages as $key => $package) {
                if (isset($package['nominal'])) {
                    $packages[$key]['nominal'] = $this->cleanMoney($package['nominal']);
                }
            }

            $request->merge(['packages' => $packages]);
        }

        // ============================================================
        // VALIDATION
        // ============================================================
        $validated = $request->validate([
            'judul' => 'required|string|max:255',
            'deskripsi' => ($isDraft ? 'nullable' : 'required') . '|string',
            'tanggal_mulai' => ($isDraft ? 'nullable' : 'required') . '|date',
            'tanggal_berakhir' => $isDraft
                ? ['nullable', 'date']
                : ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'target_donasi' => [($isDraft ? 'nullable' : 'required'), 'numeric', 'min:1'],
            'minimal_donasi' => ['nullable', 'numeric', 'min:0'],
            'kategori_id' => [($isDraft ? 'nullable' : 'required'), 'exists:kategori,id'],
            'campaign_type' => [($isDraft ? 'nullable' : 'required'), 'in:regular,emergency,sustainable'],
            'enable_nama_pekurban' => ['sometimes', 'boolean'],

            // WEBP SUPPORT
            'thumbnail' => [($isDraft || $campaign->thumbnail) ? 'nullable' : 'required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],

            'filter' => [$isDraft ? 'nullable' : 'required', 'array', 'min:1', 'max:4'],
            'filter.*' => ['exists:filter,id'],

            'packages' => ['nullable', 'array'],
            'packages.*.id' => ['nullable', 'exists:campaign_package,id'],
            'packages.*.title' => ['nullable', 'string', 'max:255'],
            'packages.*.description' => ['nullable', 'string'],
            'packages.*.nominal' => ['nullable', 'numeric', 'min:0'],

            // WEBP SUPPORT
            'packages.*.image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],

            'custom_slug' => Campaign::customSlugRules($campaign->id),
        ]);

        // ============================================================
        // TRANSACTION
        // ============================================================
        DB::beginTransaction();

        try {
            // ========================================================
            // SAVE ORIGINAL VALUES
            // ========================================================
            $oldTitle = $campaign->judul;
            $oldThumbnail = $campaign->thumbnail;

            // Simpan daftar package existing SEBELUM perubahan, agar
            // reference package historical tidak hilang.
            $existingPackages = $campaign->packages()->get();
            $existingPackageIds = $existingPackages->pluck('id')->map(fn ($id) => (int) $id)->toArray();
            $updatedPackageIds = [];

            // ========================================================
            // DETERMINE CAMPAIGN TYPE
            // ========================================================
            // Saat edit, hormati tipe yang dipilih secara eksplisit.
            // Tanggal akhir bersifat opsional dan tidak boleh memaksa
            // campaign yang diubah menjadi regular kembali ke sustainable.
            $campaignType = $validated['campaign_type'];

            // ========================================================
            // APPROVAL STATUS
            // ========================================================
            // Masuk/berpindah ke emergency atau sustainable wajib approval.
            // Berpindah dari emergency/sustainable ke regular langsung aktif
            // tanpa approval; status approval lama tidak lagi relevan.
            $approvalStatus = $campaign->approval_status;

            if (in_array($campaignType, ['emergency', 'sustainable'], true)
                && $campaign->campaign_type !== $campaignType) {
                $approvalStatus = 'pending';
            } elseif ($campaignType === 'regular') {
                $approvalStatus = null;
            }

            // ========================================================
            // MINIMAL DONATION
            // ========================================================
            $minimalDonasi = $request->minimal_donasi ?: 5000;

            // ========================================================
            // BUILD CAMPAIGN DATA
            // ========================================================
            $data = [
                'judul' => $validated['judul'],
                'deskripsi' => RichText::clean($this->processImages($validated['deskripsi'] ?? '')),
                'tanggal_mulai' => $validated['tanggal_mulai'] ?? null,
                'tanggal_berakhir' => $validated['tanggal_berakhir'] ?? null,
                'target_donasi' => $validated['target_donasi'] ?? null,
                'minimal_donasi' => $minimalDonasi,
                'kategori_id' => $validated['kategori_id'] ?? null,
                'campaign_type' => $campaignType,
                'approval_status' => $approvalStatus,
                'publication_status' => $request->input('action') === 'draft' ? 'draft' : 'published',
                // Recalculate visibility when extending an expired campaign:
                // regular campaigns go live immediately when their dates are valid,
                // while emergency/sustainable campaigns stay hidden until approved.
                'is_active' => $isDraft ? false : (
                    \Carbon\Carbon::parse($validated['tanggal_mulai'])->lte(now())
                    && (empty($validated['tanggal_berakhir']) || \Carbon\Carbon::parse($validated['tanggal_berakhir'])->gte(now()))
                    && ($campaignType === 'regular' || $approvalStatus === 'approved')
                ),
                'enable_quantity' => $request->boolean('enable_quantity'),
                'default_quantity' => max(1, min(99, (int) $request->input('default_quantity', 1))),
                'enable_nama_donatur' => $request->boolean('enable_nama_donatur') || $request->boolean('enable_donatur_name'),
                'enable_nama_pekurban' => $request->boolean('enable_nama_pekurban'),
                'enable_custom_nominal' => $request->boolean('enable_custom_nominal'),
                'custom_slug' => $request->custom_slug ?: null,
            ];

            // ========================================================
            // UPDATE SYSTEM SLUG ONLY WHEN TITLE CHANGES
            // ========================================================
            if ($oldTitle !== $validated['judul']) {
                $data['slug'] = Str::slug($validated['judul']) . '-' . time();
            }

            // ========================================================
            // HANDLE CAMPAIGN THUMBNAIL
            // ========================================================
            if ($request->hasFile('thumbnail')) {
                $thumbnail = $request->file('thumbnail')->store('campaign/thumbnail', 'public');
                if (!$thumbnail) {
                    throw ValidationException::withMessages([
                        'thumbnail' => 'Thumbnail baru gagal diunggah. Gambar lama tetap dipertahankan.',
                    ]);
                }

                if ($oldThumbnail && file_exists(storage_path('app/public/' . $oldThumbnail))) {
                    unlink(storage_path('app/public/' . $oldThumbnail));
                }

                $data['thumbnail'] = $thumbnail;
            }

            // ========================================================
            // UPDATE CAMPAIGN
            // ========================================================
            if ($campaign->custom_slug && $campaign->custom_slug !== ($data['custom_slug'] ?? null)) {
                Campaign_Url_Alias::firstOrCreate([
                    'campaign_id' => $campaign->id,
                    'custom_slug' => $campaign->custom_slug,
                ]);
            }
            $campaign->update($data);
            $campaign->refresh(); // refresh slug/custom_slug terbaru

            // ========================================================
            // UPDATE FILTER
            // ========================================================
            Campaign_Filter::where('campaign_id', $campaign->id)->delete();

            if ($request->has('filter') && is_array($request->filter)) {
                foreach ($request->filter as $filterId) {
                    Campaign_Filter::create([
                        'campaign_id' => $campaign->id,
                        'filter_id' => $filterId,
                    ]);
                }
            }

            // ========================================================
            // UPDATE PACKAGES
            // ========================================================
            if ($request->has('packages') && is_array($request->packages)) {
                foreach ($request->packages as $packageData) {
                    // Ignore invalid/empty package rows
                    if (
                        !isset($packageData['nominal'])
                        || (float) $packageData['nominal'] <= 0
                    ) {
                        continue;
                    }

                    // ID dari form berupa teks, jadi samakan tipenya dengan ID database.
                    $packageId = (int) ($packageData['id'] ?? 0);

                    // ----------------------------------------------------
                    // PACKAGE IMAGE
                    // ----------------------------------------------------
                    $imagePath = null;

                    if (
                        isset($packageData['image'])
                        && $packageData['image'] instanceof \Illuminate\Http\UploadedFile
                    ) {
                        $imagePath = $packageData['image']->store('campaign/package', 'public');
                        if (!$imagePath) {
                            throw ValidationException::withMessages([
                                'packages' => 'Gambar package gagal diunggah. Gambar sebelumnya tetap dipertahankan.',
                            ]);
                        }
                    }

                    // =================================================
                    // UPDATE EXISTING PACKAGE
                    // =================================================
                    if ($packageId && in_array($packageId, $existingPackageIds, true)) {
                        $package = Campaign_Package::find($packageId);

                        if (!$package) {
                            continue;
                        }

                        // Jangan ubah historical donation record.
                        // Package master boleh berubah jika belum digunakan.
                        $updateData = [
                            'judul' => $packageData['title'] ?? 'Package',
                            'deskripsi' => $packageData['description'] ?? null,
                            'nominal' => $packageData['nominal'],
                        ];

                        if (\Schema::hasColumn('campaign_package', 'is_active')) {
                            $updateData['is_active'] = true;
                        }

                        // Replace package image hanya ketika ada image baru
                        if ($imagePath) {
                            $oldPackageImage = $package->gambar;
                            $updateData['gambar'] = $imagePath;

                            $package->update($updateData);

                            if (
                                $oldPackageImage
                                && file_exists(storage_path('app/public/' . $oldPackageImage))
                            ) {
                                unlink(storage_path('app/public/' . $oldPackageImage));
                            }
                        } else {
                            $package->update($updateData);
                        }

                        $updatedPackageIds[] = (int) $package->id;
                        continue;
                    }

                    // =================================================
                    // CREATE NEW PACKAGE
                    // =================================================
                    $package = Campaign_Package::create([
                        'campaign_id' => $campaign->id,
                        'judul' => $packageData['title'] ?? 'Package',
                        'deskripsi' => $packageData['description'] ?? null,
                        'nominal' => $packageData['nominal'],
                        'gambar' => $imagePath,
                    ]);

                    $updatedPackageIds[] = (int) $package->id;
                }
            }

            // ========================================================
            // PACKAGE DELETION
            // ========================================================
            // JANGAN langsung hapus package yang pernah dipakai donation.
            // Hanya hapus package yang:
            // - tidak lagi dikirim dari form
            // - BELUM pernah dipakai transaksi
            // ========================================================
            $packagesToDelete = array_diff($existingPackageIds, $updatedPackageIds);

            if (!empty($packagesToDelete)) {
                $packages = Campaign_Package::whereIn('id', $packagesToDelete)->get();

                foreach ($packages as $package) {
                    // Cek apakah package pernah digunakan donation.
                    $hasHistoricalDonation = false;

                    if (\Schema::hasColumn('donasi', 'campaign_package_id')) {
                        $hasHistoricalDonation = DB::table('donasi')
                            ->where('campaign_package_id', $package->id)
                            ->exists();
                    } elseif (\Schema::hasColumn('donasi', 'package_id')) {
                        $hasHistoricalDonation = DB::table('donasi')
                            ->where('package_id', $package->id)
                            ->exists();
                    }

                    // ----------------------------------------------------
                    // HISTORICAL PACKAGE → jangan delete
                    // ----------------------------------------------------
                    if ($hasHistoricalDonation) {
                        if (\Schema::hasColumn('campaign_package', 'is_active')) {
                            $package->update(['is_active' => false]);
                        }

                        continue;
                    }

                    // ----------------------------------------------------
                    // UNUSED PACKAGE → aman untuk dihapus
                    // ----------------------------------------------------
                    if (
                        $package->gambar
                        && file_exists(storage_path('app/public/' . $package->gambar))
                    ) {
                        unlink(storage_path('app/public/' . $package->gambar));
                    }

                    $package->delete();
                }
            }

            // ========================================================
            // COMMIT
            // ========================================================
            DB::commit();

            // ========================================================
            // REDIRECT
            // ========================================================
            $campaign->refresh();

            $message = $request->input('action') === 'draft'
                ? 'Draft campaign berhasil diperbarui.'
                : ($campaign->approval_status === 'pending'
                    ? 'Campaign berhasil diupdate dan menunggu persetujuan admin'
                    : 'Campaign berhasil diupdate');

            // Halaman publik hanya bisa dibuka jika campaign lolos filter di show().
            $tampilPublik = $campaign->publication_status === 'published'
                && $campaign->is_active
                && ($campaign->campaign_type === 'regular'
                    || in_array($campaign->approval_status, ['approved', null], true));

            $tujuan = $request->input('action') === 'draft'
                ? route('campaign.edit', $campaign)
                : ($tampilPublik
                    ? $campaign->public_url
                    : ($isOwner ? route('penggalang.dashboard') : route('home')));

            // Edit yang dibuka dari dashboard penggalang kembali ke dashboard.
            // Hanya nilai persis ini yang diterima, sehingga tidak bisa dipakai untuk open redirect.
            if ($isOwner && $request->input('action') !== 'draft'
                && $request->input('return_to') === '/penggalang/dashboard') {
                $tujuan = route('penggalang.dashboard');
            }

            return redirect($tujuan)
                ->with('success', $message);

        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            // ========================================================
            // ROLLBACK
            // ========================================================
            DB::rollBack();

            \Log::error('Campaign update failed', [
                'campaign_id' => $campaign->id,
                'user_id' => auth()->id(),
                'exception_class' => get_class($e),
            ]);

            return back()
                ->withInput()
                ->with('error', 'Terjadi kesalahan saat memperbarui campaign. Silakan coba lagi.');
        }
    }

    private function processImages(string $html): string
    {
        return preg_replace_callback(
            '~<img\b([^>]*?)\bsrc=(["\'])data:image/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+\/=]+)\2([^>]*)>~i',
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
                        'deskripsi' => 'Gambar di dalam konten tidak valid. Silakan unggah ulang.',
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
                        'deskripsi' => 'Format gambar di dalam konten tidak didukung.',
                    ]);
                }
                $extension = $allowedMimeTypes[$mimeType];

                // Pastikan ekstensi valid
                if ($extension === 'jpg') {
                    $extension = 'jpeg';
                }

                // Buat nama file unik
                $filename = Str::uuid() . '.' . $extension;

                // Simpan ke storage/app/public/campaign
                $path = 'campaign/gambar/' . $filename;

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
    }

    public function destroy(Campaign $campaign)
    {
        $penggalang = auth()->user()->penggalangDana;
        $isOwner = $penggalang && (int) $campaign->penggalang_dana_id === (int) $penggalang->id;
        $isAdmin = auth()->user()->isAdmin();

        if (!$isOwner && !$isAdmin) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus campaign ini.');
        }

        $campaign->delete();

        return back()->with(
            'success',
            'Campaign berhasil dihapus.'
        );
    }
}