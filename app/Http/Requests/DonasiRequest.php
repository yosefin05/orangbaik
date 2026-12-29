<?php

namespace App\Http\Requests;

use App\Models\Campaign;
use App\Models\Campaign_Package;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DonasiRequest extends FormRequest
{
    private ?int $resolvedMinimumDonation = null;
    private ?Campaign $resolvedCampaign = null;
    private ?Campaign_Package $resolvedPackage = null;
    private int $resolvedPackageQuantity = 1;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize payment inputs and calculate the authoritative amount.
     * Package prices always come from the database, never from the browser.
     */
    protected function prepareForValidation(): void
    {
        $campaign = $this->resolveCampaign();
        $packageId = (int) $this->input('campaign_package_id', 0);
        $package = $packageId > 0 ? $this->resolvePackage($packageId) : null;

        $quantity = 1;
        if ($package && $campaign?->enable_quantity) {
            $quantity = (int) $this->input(
                'package_quantity',
                $campaign->default_quantity ?: 1
            );
        }
        $this->resolvedPackageQuantity = $quantity;

        $customEnabled = (bool) $campaign?->enable_custom_nominal;
        $customNominal = $customEnabled
            ? (int) $this->input('nominal_lainnya', 0)
            : 0;

        $presetNominal = (int) $this->input('nominal', 0);
        $effectiveNominal = $customNominal > 0 ? $customNominal : $presetNominal;

        if ($packageId > 0) {
            if ($package) {
                $effectiveNominal = (int) $package->nominal * max(1, min(99, $quantity));
                $this->merge(['nominal_lainnya' => null]);
            } else {
                $this->merge(['campaign_package_id' => -1]);
            }
        } else {
            $this->merge(['campaign_package_id' => null]);
        }

        if (!$customEnabled || $package) {
            $this->merge(['nominal_lainnya' => null]);
        }

        $this->merge([
            'nominal' => $effectiveNominal > 0 ? $effectiveNominal : null,
            'package_quantity' => $quantity,
            // Nama donatur selalu diterima; pengaturan campaign lama tidak boleh
            // menghapus identitas yang diisi pengguna.
            'nama_donatur' => trim((string) $this->input('nama_donatur', '')) ?: null,
            // Hanya pilihan sembunyikan nama yang menentukan status anonim donatur.
            'is_anonim' => $this->boolean('anonymous_donor'),
            // Identitas pada doa terpisah dari identitas di daftar donatur/transaksi.
            'is_anonim_doa' => $this->boolean('anonymous_prayer_name'),
        ]);
    }

    public function package(): ?Campaign_Package
    {
        return $this->resolvedPackage;
    }

    public function packageQuantity(): int
    {
        return $this->resolvedPackageQuantity;
    }

    private function resolveCampaign(): ?Campaign
    {
        if ($this->resolvedCampaign !== null) {
            return $this->resolvedCampaign;
        }

        $slug = $this->route('slug');
        if (!$slug) {
            return null;
        }

        return $this->resolvedCampaign = Campaign::query()
            ->where('slug', $slug)
            ->orWhere('custom_slug', $slug)
            ->first();
    }

    private function resolvePackage(int $packageId): ?Campaign_Package
    {
        $campaign = $this->resolveCampaign();
        if (!$campaign) {
            return null;
        }

        $package = Campaign_Package::query()
            ->where('id', $packageId)
            ->where('campaign_id', $campaign->id)
            ->first();

        return $this->resolvedPackage = (
            $package && $package->is_selectable
        ) ? $package : null;
    }

    public function rules(): array
    {
        $minDonasi = $this->minimumDonation();
        $campaign = $this->resolveCampaign();
        $hasSelectablePackages = $campaign
            ? $campaign->packages()->where('is_active', true)->where('nominal', '>', 0)->exists()
            : false;

        $rules = [
            'payment_channel_id' => 'required|integer|exists:payment_channels,id',
            'package_quantity' => 'required|integer|min:1|max:99',
            'nominal' => 'required|integer|min:' . $minDonasi,
            'nominal_lainnya' => 'nullable|integer|min:' . $minDonasi,
            'nama_donatur' => 'required_unless:anonymous_donor,on|nullable|string|max:100',
            'sapaan' => 'required|in:Kak,Pak,Bu',
            'no_hp' => 'required|string|max:20',
            'pesan' => 'nullable|string|max:255',
            'is_anonim' => 'boolean',
            'is_anonim_doa' => 'boolean',
        ];

        $rules['campaign_package_id'] = $hasSelectablePackages
            ? [
                'required',
                'integer',
                Rule::exists('campaign_package', 'id')->where(
                    fn ($query) => $query
                        ->where('campaign_id', $campaign->id)
                        ->where('is_active', true)
                        ->where('nominal', '>', 0)
                ),
            ]
            : 'prohibited';

        $canCollectPekurban = $hasSelectablePackages
            && $campaign?->enable_nama_pekurban
            && $this->package() !== null;

        if ($canCollectPekurban) {
            $maxNames = $campaign->enable_quantity
                ? min(99, max(1, $this->packageQuantity()))
                : 1;
            $rules['nama_pekurban'] = ['nullable', 'array', 'max:' . $maxNames];
            $rules['nama_pekurban.*'] = ['nullable', 'string', 'max:100'];
        } else {
            $rules['nama_pekurban'] = 'prohibited';
            $rules['nama_pekurban.*'] = 'prohibited';
        }

        return $rules;
    }

    public function messages(): array
    {
        $minimumLabel = 'Rp' . number_format($this->minimumDonation(), 0, ',', '.');

        return [
            'payment_channel_id.required' => 'Silakan pilih metode pembayaran.',
            'payment_channel_id.exists' => 'Metode pembayaran tidak valid.',
            'campaign_package_id.min' => 'Package yang dipilih tidak tersedia. Silakan pilih ulang.',
            'campaign_package_id.required' => 'Silakan pilih package donasi.',
            'campaign_package_id.exists' => 'Package yang dipilih tidak tersedia untuk campaign ini.',
            'package_quantity.min' => 'Jumlah package minimal 1.',
            'package_quantity.max' => 'Jumlah package maksimal 99.',
            'nama_pekurban.max' => 'Nama pekurban tidak boleh melebihi jumlah package.',
            'nominal.required' => 'Silakan masukkan nominal donasi.',
            'nominal.min' => 'Minimal donasi ' . $minimumLabel . '.',
            'nominal_lainnya.min' => 'Minimal donasi ' . $minimumLabel . '.',
            'no_hp.required' => 'Nomor telepon wajib diisi.',
        ];
    }

    private function minimumDonation(): int
    {
        if ($this->resolvedMinimumDonation !== null) {
            return $this->resolvedMinimumDonation;
        }

        $paymentMinimum = (int) config('payment.minimum_amount', 1000);
        $campaignMinimum = (int) ($this->resolveCampaign()?->minimal_donasi ?? 1000);

        return $this->resolvedMinimumDonation = max($paymentMinimum, $campaignMinimum);
    }
}
