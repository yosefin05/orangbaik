<?php

namespace App\Http\Requests;

use App\Models\Campaign;
use App\Models\Campaign_Package;
use Illuminate\Foundation\Http\FormRequest;

class DonasiRequest extends FormRequest
{
    private ?int $resolvedMinimumDonation = null;

    private ?Campaign_Package $resolvedPackage = null;

    /**
     * Tentukan apakah user diizinkan membuat request ini.
     * Guest donation diizinkan (user_id nullable di donasi).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalisasi data sebelum validasi:
     * - merge nominal_lainnya → nominal jika custom diisi
     * - merge anonymous_donor/anonymous_message → is_anonim
     */
    protected function prepareForValidation(): void
    {
        $customNominal = (int) $this->input('nominal_lainnya', 0);
        $presetNominal = (int) $this->input('nominal', 0);

        // Custom nominal override preset jika diisi dan > 0
        $effectiveNominal = ($customNominal > 0) ? $customNominal : $presetNominal;

        // is_anonim = true jika salah satu checkbox anonymous dicentang
        $isAnonim = $this->boolean('anonymous_donor') || $this->boolean('anonymous_message');

        // Package: nominal SELALU diambil dari database, bukan dari frontend.
        // Package harus milik campaign pada URL, aktif, dan bernominal > 0.
        $packageId = (int) $this->input('campaign_package_id', 0);
        if ($packageId > 0) {
            $package = $this->resolvePackage($packageId);

            if ($package) {
                $effectiveNominal = (int) $package->nominal;
                $this->merge(['nominal_lainnya' => null]);
            } else {
                // Memicu error validasi pada rules() (exists gagal).
                $this->merge(['campaign_package_id' => -1]);
            }
        } else {
            $this->merge(['campaign_package_id' => null]);
        }

        $this->merge([
            'nominal'   => $effectiveNominal > 0 ? $effectiveNominal : null,
            'is_anonim' => $isAnonim,
        ]);
    }

    public function package(): ?Campaign_Package
    {
        return $this->resolvedPackage;
    }

    private function resolvePackage(int $packageId): ?Campaign_Package
    {
        $campaignId = Campaign::query()
            ->where('slug', $this->route('slug'))
            ->orWhere('custom_slug', $this->route('slug'))
            ->value('id');

        if (!$campaignId) {
            return null;
        }

        $package = Campaign_Package::query()
            ->where('id', $packageId)
            ->where('campaign_id', $campaignId)
            ->first();

        return $this->resolvedPackage = ($package && $package->is_selectable) ? $package : null;
    }

    /**
     * Aturan validasi.
     */
    public function rules(): array
    {
        $minDonasi = $this->minimumDonation();

        return [
            'payment_channel_id' => 'required|integer|exists:payment_channels,id',
            'campaign_package_id' => 'nullable|integer|min:1',
            'nominal'            => 'required|integer|min:' . $minDonasi,
            'nominal_lainnya'    => 'nullable|integer|min:' . $minDonasi,
            'nama_donatur'       => 'nullable|string|max:100',
            'sapaan'             => 'required|in:Kak,Pak,Bu',
            'no_hp'              => 'required|string|max:20',
            'pesan'              => 'nullable|string|max:255',
            'is_anonim'          => 'boolean',
        ];
    }

    /**
     * Pesan error kustom.
     */
    public function messages(): array
    {
        $minimumLabel = 'Rp' . number_format($this->minimumDonation(), 0, ',', '.');

        return [
            'payment_channel_id.required' => 'Silakan pilih metode pembayaran.',
            'payment_channel_id.exists'   => 'Metode pembayaran tidak valid.',
            'campaign_package_id.min'     => 'Package yang dipilih tidak tersedia. Silakan pilih ulang.',
            'nominal.required'            => 'Silakan masukkan nominal donasi.',
            'nominal.min'                 => 'Minimal donasi ' . $minimumLabel . '.',
            'nominal_lainnya.min'         => 'Minimal donasi ' . $minimumLabel . '.',
            'no_hp.required'              => 'Nomor telepon wajib diisi.',
        ];
    }

    private function minimumDonation(): int
    {
        if ($this->resolvedMinimumDonation !== null) {
            return $this->resolvedMinimumDonation;
        }

        $paymentMinimum = (int) config('payment.minimum_amount', 1000);
        $campaignSlug = $this->route('slug');
        $campaignMinimum = 1000;

        if ($campaignSlug) {
            $campaignMinimum = (int) (Campaign::query()
                ->where('slug', $campaignSlug)
                ->orWhere('custom_slug', $campaignSlug)
                ->value('minimal_donasi') ?? 1000);
        }

        return $this->resolvedMinimumDonation = max($paymentMinimum, $campaignMinimum);
    }
}
