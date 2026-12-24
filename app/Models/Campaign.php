<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class Campaign extends Model
{
    protected $table = 'campaign';

    protected $fillable = [
        'thumbnail',
        'judul',
        'slug',
        'deskripsi',
        'is_active',
        'tanggal_mulai',
        'tanggal_berakhir',
        'target_donasi',
        'minimal_donasi',
        'kategori_id',
        'penggalang_dana_id',
        'verified_by',
        'verified_at',
        'enable_quantity',
        'default_quantity',
        'enable_nama_donatur',
        'enable_nama_pekurban',
        'enable_custom_nominal',
        'campaign_type',
        'approval_status',
        'approved_at',
        'approved_by',
        'rejection_reason',
        'custom_slug',
        'is_featured_hero',
        'hero_sort_order',
        'publication_status',
    ];

    protected $casts = [
        'verified_at' => 'datetime',
        'is_active' => 'boolean',
        'approved_at' => 'datetime',
        'tanggal_mulai' => 'datetime',
        'tanggal_berakhir' => 'datetime',
        'default_quantity' => 'integer',
        'enable_quantity' => 'boolean',
        'enable_nama_donatur' => 'boolean',
        'enable_nama_pekurban' => 'boolean',
        'enable_custom_nominal' => 'boolean',
        'is_featured_hero' => 'boolean',
        'hero_sort_order' => 'integer',
    ];

    // ============================================================
    // RELASI
    // ============================================================

    public function filter()
    {
        return $this->belongsToMany(
            Filter::class,
            'campaign_filter',
            'campaign_id',
            'filter_id'
        );
    }

    public function kategori()
    {
        return $this->belongsTo(Kategori::class, 'kategori_id');
    }

    public function penggalangDana()
    {
        return $this->belongsTo(Penggalang_Dana::class, 'penggalang_dana_id');
    }


    public function campaignFilter()
    {
        return $this->hasMany(Campaign_Filter::class);
    }

    public function campaignUpdates()
    {
        return $this->hasMany(Campaign_Update::class)->where('status', 'published')->latest();
    }

    public function campaignFundraisers()
    {
        return $this->hasMany(Campaign_Fundraiser::class);
    }

    public function fundraisers()
    {
        return $this->hasMany(Campaign_Fundraiser::class);
    }

    public function donasi()
    {
        return $this->hasMany(Donasi::class);
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function packages()
    {
        return $this->hasMany(Campaign_Package::class);
    }

    /**
     * Package yang boleh dipilih donatur (aktif & nominal > 0).
     */
    public function selectablePackages()
    {
        return $this->packages->filter(fn ($package) => $package->is_selectable)->values();
    }

    public function urlAliases()
    {
        return $this->hasMany(Campaign_Url_Alias::class);
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    // ============================================================
    // SCOPES
    // ============================================================

    public function scopeEmergency($query)
    {
        return $query->where('campaign_type', 'emergency')
            ->where('approval_status', 'approved');
    }

    public function scopeSustainable($query)
    {
        return $query->where('campaign_type', 'sustainable')
            ->where('approval_status', 'approved');
    }

    public function scopeRegular($query)
    {
        return $query->where('campaign_type', 'regular');
    }

    public function scopePendingApproval($query)
    {
        return $query->whereIn('campaign_type', ['emergency', 'sustainable'])
            ->where('approval_status', 'pending');
    }

    public function scopeActive($query)
    {
        return $query->where('publication_status', 'published')->where('is_active', true);
    }

    public function scopeApproved($query)
    {
        return $query->where(function ($q) {
            $q->where('campaign_type', 'regular')
                ->orWhere('approval_status', 'approved');
        });
    }

    // ============================================================
    // HELPER METHODS
    // ============================================================

    public function needsApproval()
    {
        return in_array($this->campaign_type, ['emergency', 'sustainable'])
            && $this->approval_status === 'pending';
    }

    public function isApproved()
    {
        if (in_array($this->campaign_type, ['emergency', 'sustainable'])) {
            return $this->approval_status === 'approved';
        }
        return true;
    }

    public function isOwner($userId)
    {
        return $this->penggalangDana && $this->penggalangDana->user_id == $userId;
    }

    public function isFundraiser($userId)
    {
        return $this->fundraisers()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->exists();
    }

    public function getFundraiserByUser($userId)
    {
        return $this->fundraisers()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->first();
    }

    public function getActiveFundraisers()
    {
        return $this->fundraisers()
            ->where('status', 'active')
            ->get();
    }

    public function getFundraisersCount()
    {
        return $this->fundraisers()
            ->where('status', 'active')
            ->count();
    }

    public function isTimeActive(): bool
    {
        $now = now();
        $start = $this->tanggal_mulai
            ? \Carbon\Carbon::parse($this->tanggal_mulai)->startOfDay()
            : null;
        $end = $this->tanggal_berakhir
            ? \Carbon\Carbon::parse($this->tanggal_berakhir)->endOfDay()
            : null;

        return (!$start || $now->greaterThanOrEqualTo($start))
            && (!$end || $now->lessThanOrEqualTo($end));
    }

    public function updateActiveStatus(): void
    {
        $this->is_active = $this->publication_status === 'published'
            && $this->isTimeActive()
            && $this->isApproved();
        $this->save();
    }

    public function getRouteSlug(): string
    {
        return $this->custom_slug ?? $this->slug;
    }

    public function getPublicUrlAttribute(): string
    {
        return $this->custom_slug
            ? url('/' . $this->custom_slug)
            : route('campaign.show', $this->slug);
    }

    public static function reservedCustomSlugs(): array
    {
        return [
            'admin', 'ajak', 'api', 'berita', 'campaign', 'create', 'donasi', 'dokumen-penggalang',
            'confirm-password', 'email', 'forgot-password', 'fundraiser', 'kalkulator', 'kalkulator-zakat', 'kwitansi', 'login',
            'logout', 'payment', 'penggalang', 'penggalang-dana', 'penggalang_dana_organisasi',
            'edit', 'profile', 'profile-user', 'profil', 'profil-penggalang', 'register', 'reset-password',
            'search', 'set-intended-url', 'storage', 'syarat-ketentuan', 'tentang', 'verify-email',
            'verifikasi-penggalang', 'pusat-bantuan', 'riwayat-donasi',
        ];
    }

    public static function customSlugRules(?int $ignoreId = null): array
    {
        $unique = Rule::unique('campaign', 'custom_slug');
        if ($ignoreId !== null) {
            $unique->ignore($ignoreId);
        }

        return [
            'nullable', 'string', 'max:120',
            'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            $unique,
            Rule::notIn(self::reservedCustomSlugs()),
            function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId): void {
                // Route words and another campaign's current custom URL are already
                // rejected by notIn/unique above; this covers the other root-URL owners.
                $conflict = \App\Support\RootUrl::conflict((string) $value, $ignoreId);

                if ($conflict === \App\Support\RootUrl::CAMPAIGN_SLUG) {
                    $fail('Custom URL tidak boleh sama dengan slug otomatis campaign lain.');
                } elseif (in_array($conflict, [
                    \App\Support\RootUrl::CAMPAIGN_OLD_URL,
                    \App\Support\RootUrl::SHORT_ALIAS,
                    \App\Support\RootUrl::SHORT_ALIAS_HISTORY,
                ], true)) {
                    $fail('Custom URL sudah dipakai sebagai link pendek fundraiser atau URL lama campaign lain.');
                }
            },
        ];
    }

    /**
     * Alias backward-compatibility untuk tanggal_selesai -> tanggal_berakhir
     */
    public function getTanggalSelesaiAttribute()
    {
        return $this->tanggal_berakhir;
    }

    /**
     * Total nominal donasi yang sudah SETTLEMENT (uang yang benar-benar diterima).
     */
    public function getTotalDonasiSuccess(): int
    {
        return (int) $this->donasi()
            ->whereHas('pembayaran', fn($q) => $q->where('transaction_status', 'settlement'))
            ->sum('nominal');
    }

    /**
     * Alias backward-compat — selalu settlement.
     */
    public function getTotalDonasi(): int
    {
        return $this->getTotalDonasiSuccess();
    }

    /**
     * Jumlah aksi donasi berhasil (SETTLEMENT), bukan jumlah akun unik.
     */
    public function getDonaturCount(): int
    {
        return self::countSettlementDonationActions($this->donasi()
            ->whereHas('pembayaran', fn($q) => $q->where('transaction_status', 'settlement'))
            ->get());
    }

    public static function countUniqueSettlementDonors($donations): int
    {
        return $donations->mapWithKeys(function (Donasi $donasi): array {
            return [$donasi->donor_identity_key => true];
        })->count();
    }

    /**
     * Hitung jumlah aksi donasi yang berhasil, bukan jumlah identitas donatur unik.
     * Satu orang yang menyelesaikan tiga transaksi dihitung sebagai tiga aksi.
     */
    public static function countSettlementDonationActions($donations): int
    {
        return $donations->count();
    }

    public function getProgressPercentage(): float
    {
        if ($this->target_donasi <= 0) {
            return 0;
        }
        $total = $this->getTotalDonasiSuccess();
        return min(100, ($total / $this->target_donasi) * 100);
    }

    public function isDonatable(): bool
    {
        return $this->publication_status === 'published'
            && $this->is_active
            && $this->isApproved()
            && $this->isTimeActive()
            && $this->target_donasi > 0;
    }

    public function getRemainingDays(): int
    {
        if ($this->tanggal_berakhir === null) {
            return PHP_INT_MAX;
        }

        $end = \Carbon\Carbon::parse($this->tanggal_berakhir)->endOfDay();
        $remainingSeconds = now()->diffInSeconds($end, false);

        return $remainingSeconds <= 0
            ? 0
            : (int) ceil($remainingSeconds / 86400);
    }

    /**
     * Satu sumber status waktu untuk kartu campaign dan halaman detail.
     * Batas akhir tanggal dihitung sampai 23:59:59; sisa < 24 jam
     * selalu ditampilkan sebagai "Segera Berakhir".
     */
    public function getTimeStatus(): array
    {
        $now = now();
        $start = $this->tanggal_mulai
            ? \Carbon\Carbon::parse($this->tanggal_mulai)->startOfDay()
            : null;

        if ($start && $now->lt($start)) {
            $days = max(1, (int) ceil($now->diffInSeconds($start, false) / 86400));

            return [
                'label' => "Mulai dalam {$days} hari",
                'class' => 'is-upcoming',
                'remaining_days' => $days,
                'unlimited' => false,
                'ended' => false,
            ];
        }

        if ($this->tanggal_berakhir === null) {
            return [
                'label' => 'Tanpa batas waktu',
                'class' => 'is-ongoing',
                'remaining_days' => null,
                'unlimited' => true,
                'ended' => false,
            ];
        }

        $end = \Carbon\Carbon::parse($this->tanggal_berakhir)->endOfDay();
        $remainingSeconds = $now->diffInSeconds($end, false);

        if ($remainingSeconds <= 0) {
            return [
                'label' => 'Campaign berakhir',
                'class' => 'is-ended',
                'remaining_days' => 0,
                'unlimited' => false,
                'ended' => true,
            ];
        }

        if ($remainingSeconds < 86400) {
            return [
                'label' => 'Segera Berakhir',
                'class' => 'is-urgent',
                'remaining_days' => 0,
                'unlimited' => false,
                'ended' => false,
            ];
        }

        $days = (int) ceil($remainingSeconds / 86400);

        return [
            'label' => "{$days} Hari lagi",
            'class' => $days <= 3 ? 'is-urgent' : 'is-ongoing',
            'remaining_days' => $days,
            'unlimited' => false,
            'ended' => false,
        ];
    }

    public function getStatusText(): string
    {
        // Approval/rejection is a workflow state and must not be hidden by
        // is_active, which is recalculated separately from dates and approval.
        if ($this->approval_status === 'rejected') {
            return 'Ditolak';
        }

        if (in_array($this->campaign_type, ['emergency', 'sustainable'], true)
            && $this->approval_status === 'pending') {
            return 'Menunggu Persetujuan Admin';
        }

        if ($this->tanggal_berakhir
            && now()->gt(\Carbon\Carbon::parse($this->tanggal_berakhir)->endOfDay())) {
            return 'Kedaluwarsa';
        }

        if ($this->tanggal_mulai && $this->tanggal_mulai->isFuture()) {
            return 'Akan Datang';
        }

        if (!$this->is_active) {
            return 'Tidak Aktif';
        }

        return 'Aktif';
    }

    public function getStatusColor(): string
    {
        return match ($this->getStatusText()) {
            'Aktif' => 'success',
            'Menunggu Persetujuan Admin' => 'warning',
            'Akan Datang' => 'info',
            'Kedaluwarsa' => 'secondary',
            'Ditolak', 'Tidak Aktif' => 'danger',
            default => 'secondary'
        };
    }
}
