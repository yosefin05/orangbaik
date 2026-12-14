<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use App\Models\PaymentChannel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class PaymentGatewayController extends Controller
{
    public function index()
    {
        $gateways = PaymentGateway::withCount('channels')
            ->orderBy('id')
            ->get();

        return view('admin.payment.gateway.index', compact('gateways'));
    }

    /**
     * Dedicated configuration workspace for each built-in payment provider.
     * Secrets are never passed to the view; only presence flags are exposed.
     */
    public function show(PaymentGateway $gateway)
    {
        abort_unless(in_array($gateway->code, ['midtrans', 'flip', 'manual'], true), 404);

        $gateway->loadCount('channels');
        $channels = $gateway->channels()->orderBy('sort_order')->get();
        $routingOptions = PaymentGateway::whereIn('code', ['midtrans', 'flip', 'manual'])->orderBy('id')->get();
        $methodCatalog = $this->methodCatalogFor($gateway->code);
        $registeredCodes = $channels->pluck('channel_code')->map(fn ($code) => strtolower($code))->all();
        $availableMethods = collect($methodCatalog)
            ->reject(fn ($method) => in_array($method['channel_code'], $registeredCodes, true))
            ->values();

        $credentialKeys = [
            'sandbox_server_key', 'sandbox_client_key', 'sandbox_signature_secret_key',
            'production_server_key', 'production_client_key', 'production_signature_secret_key',
            'sandbox_api_key', 'production_api_key',
            'sandbox_webhook_token', 'production_webhook_token',
            'staging_api_key', 'staging_webhook_token',
        ];
        $credentialFlags = [];
        foreach ($credentialKeys as $key) {
            $credentialFlags[$key] = $gateway->hasConfigValue($key);
        }

        return view('admin.payment.gateway.show', compact('gateway', 'channels', 'credentialFlags', 'routingOptions', 'availableMethods'));
    }



    /**
     * Reveal one stored credential only after an explicit, rate-limited admin POST.
     */
    public function revealCredential(Request $request, PaymentGateway $gateway)
    {
        abort_unless(in_array($gateway->code, ['midtrans', 'flip'], true), 404);

        $validated = $request->validate([
            'key' => ['required', 'string', 'in:sandbox_server_key,sandbox_client_key,sandbox_signature_secret_key,production_server_key,production_client_key,production_signature_secret_key,sandbox_api_key,production_api_key,sandbox_webhook_token,production_webhook_token,staging_api_key,staging_webhook_token'],
        ]);

        $key = $validated['key'];
        $value = $gateway->getConfigValue($key);

        if (!filled($value)) {
            return response()->json(['message' => 'Kredensial tidak tersedia.'], 404)
                ->header('Cache-Control', 'no-store, private, max-age=0');
        }

        Log::notice('Payment gateway credential revealed by administrator.', [
            'admin_id' => $request->user()->getAuthIdentifier(),
            'gateway_id' => $gateway->getKey(),
            'credential_key' => $key,
        ]);

        return response()->json(['value' => $value])
            ->header('Cache-Control', 'no-store, private, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    /**
     * Built-in methods supported by the current provider adapters.
     * This catalog does not inspect live merchant-account activation.
     */
    private function methodCatalogFor(string $provider): array
    {
        return match ($provider) {
            'midtrans' => [
                ['name' => 'GoPay', 'channel_code' => 'gopay', 'payment_type' => 'instant'],
                ['name' => 'OVO', 'channel_code' => 'ovo', 'payment_type' => 'instant'],
                ['name' => 'DANA', 'channel_code' => 'dana', 'payment_type' => 'instant'],
                ['name' => 'ShopeePay', 'channel_code' => 'shopeepay', 'payment_type' => 'instant'],
            ],
            'flip' => [
                ['name' => 'OVO', 'channel_code' => 'ovo', 'payment_type' => 'instant'],
                ['name' => 'DANA', 'channel_code' => 'dana', 'payment_type' => 'instant'],
                ['name' => 'QRIS', 'channel_code' => 'qris', 'payment_type' => 'instant'],
                ['name' => 'ShopeePay', 'channel_code' => 'shopeepay_app', 'payment_type' => 'instant'],
                ['name' => 'LinkAja', 'channel_code' => 'linkaja', 'payment_type' => 'instant'],
                ['name' => 'BCA Virtual Account', 'channel_code' => 'bca', 'payment_type' => 'va'],
                ['name' => 'BCA Virtual Account (Facilitator)', 'channel_code' => 'bca_direct', 'payment_type' => 'va'],
                ['name' => 'BNI Virtual Account', 'channel_code' => 'bni', 'payment_type' => 'va'],
                ['name' => 'BRI Virtual Account', 'channel_code' => 'bri', 'payment_type' => 'va'],
                ['name' => 'Mandiri Virtual Account', 'channel_code' => 'mandiri', 'payment_type' => 'va'],
                ['name' => 'Permata Virtual Account', 'channel_code' => 'permata', 'payment_type' => 'va'],
                ['name' => 'CIMB Niaga Virtual Account', 'channel_code' => 'cimb', 'payment_type' => 'va'],
                ['name' => 'Danamon Virtual Account', 'channel_code' => 'danamon', 'payment_type' => 'va'],
                ['name' => 'BSI Virtual Account', 'channel_code' => 'bsi', 'payment_type' => 'va'],
                ['name' => 'SeaBank Virtual Account', 'channel_code' => 'seabank', 'payment_type' => 'va'],
            ],
            default => [],
        };
    }

    /**
     * Register one built-in method in OrangBaik. New methods start hidden until
     * an admin explicitly enables them after provider-side activation.
     */
    public function registerMethod(Request $request, PaymentGateway $gateway)
    {
        abort_unless(in_array($gateway->code, ['midtrans', 'flip'], true), 404);

        $request->validate(['channel_code' => 'required|string|max:50']);

        $method = collect($this->methodCatalogFor($gateway->code))
            ->firstWhere('channel_code', strtolower($request->input('channel_code')));

        if (!$method) {
            return back()->with('error', 'Metode tersebut tidak tersedia pada katalog adapter provider ini.');
        }

        if ($gateway->channels()->where('channel_code', $method['channel_code'])->exists()) {
            return back()->with('warning', 'Metode tersebut sudah terdaftar pada provider ini.');
        }

        PaymentChannel::create([
            'payment_gateway_id' => $gateway->id,
            'name' => $method['name'],
            'channel_code' => $method['channel_code'],
            'payment_type' => $method['payment_type'],
            'sort_order' => ((int) $gateway->channels()->max('sort_order')) + 1,
            'is_active' => false,
        ]);

        return redirect()
            ->route('admin.payment.gateway.show', $gateway)
            ->with('success', $method['name'] . ' berhasil ditambahkan. Aktifkan metode pada dashboard merchant sebelum menampilkannya kepada donatur.');
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:50|unique:payment_gateways,code',
            'driver' => 'nullable|in:midtrans,flip,manual',
            'description' => 'nullable|string|max:255',
            'api_key' => 'nullable|string|max:500',
            'server_key' => 'nullable|string|max:500',
            'client_key' => 'nullable|string|max:500',
            'signature_secret_key' => 'nullable|string|max:500',
            'webhook_token' => 'nullable|string|max:500',
            'sandbox_server_key' => 'nullable|string|max:500',
            'sandbox_client_key' => 'nullable|string|max:500',
            'sandbox_signature_secret_key' => 'nullable|string|max:500',
            'production_server_key' => 'nullable|string|max:500',
            'production_client_key' => 'nullable|string|max:500',
            'production_signature_secret_key' => 'nullable|string|max:500',
            'sandbox_api_key' => 'nullable|string|max:500',
            'production_api_key' => 'nullable|string|max:500',
            'sandbox_webhook_token' => 'nullable|string|max:500',
            'production_webhook_token' => 'nullable|string|max:500',
            'staging_api_key' => 'nullable|string|max:500',
            'staging_webhook_token' => 'nullable|string|max:500',
            'staging_base_url' => 'nullable|url|max:255',
            'credential_mode' => 'nullable|in:sandbox,staging,production',
            'endpoint_url' => 'prohibited',
            'is_production' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $code = Str::slug($request->code);
        if (!in_array($code, ['midtrans', 'flip', 'manual'], true)) {
            return back()->withInput()->withErrors([
                'code' => 'Provider baru belum dapat ditambahkan sebelum adapter integrasinya tersedia.',
            ]);
        }

        $config = PaymentGateway::secureConfigForStorage([
            'api_key' => $request->input('api_key'),
            'server_key' => $request->input('server_key'),
            'client_key' => $request->input('client_key'),
            'signature_secret_key' => $request->input('signature_secret_key'),
            'webhook_token' => $request->input('webhook_token'),
            'sandbox_server_key' => $request->input('sandbox_server_key'),
            'sandbox_client_key' => $request->input('sandbox_client_key'),
            'sandbox_signature_secret_key' => $request->input('sandbox_signature_secret_key'),
            'production_server_key' => $request->input('production_server_key'),
            'production_client_key' => $request->input('production_client_key'),
            'production_signature_secret_key' => $request->input('production_signature_secret_key'),
            'sandbox_api_key' => $request->input('sandbox_api_key'),
            'production_api_key' => $request->input('production_api_key'),
            'sandbox_webhook_token' => $request->input('sandbox_webhook_token'),
            'production_webhook_token' => $request->input('production_webhook_token'),
            'is_production' => $request->boolean('is_production'),
        ]);

        $gateway = PaymentGateway::create([
            'name' => $request->name,
            'code' => $code,
            'driver' => $request->input('driver', $code),
            'description' => $request->description,
            'is_active' => false,
            'config' => $config,
        ]);

        if ($code === 'manual') {
            $gateway->update(['is_active' => true]);
        }

        return redirect()
            ->route('admin.payment.gateway.index')
            ->with('success', "Gateway {$gateway->name} berhasil disimpan. Periksa konfigurasi sebelum mengaktifkan.");
    }

    public function update(Request $request, PaymentGateway $gateway)
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'api_key' => 'nullable|string|max:500',
            'server_key' => 'nullable|string|max:500',
            'client_key' => 'nullable|string|max:500',
            'signature_secret_key' => 'nullable|string|max:500',
            'webhook_token' => 'nullable|string|max:500',
            'sandbox_server_key' => 'nullable|string|max:500',
            'sandbox_client_key' => 'nullable|string|max:500',
            'sandbox_signature_secret_key' => 'nullable|string|max:500',
            'production_server_key' => 'nullable|string|max:500',
            'production_client_key' => 'nullable|string|max:500',
            'production_signature_secret_key' => 'nullable|string|max:500',
            'sandbox_api_key' => 'nullable|string|max:500',
            'production_api_key' => 'nullable|string|max:500',
            'sandbox_webhook_token' => 'nullable|string|max:500',
            'production_webhook_token' => 'nullable|string|max:500',
            'staging_api_key' => 'nullable|string|max:500',
            'staging_webhook_token' => 'nullable|string|max:500',
            'staging_base_url' => 'nullable|url|max:255',
            'credential_mode' => 'nullable|in:sandbox,staging,production',
            'endpoint_url' => 'prohibited',
            'is_production' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $existingConfig = $gateway->config ?? [];
        $newConfig = $existingConfig;

        foreach ([
            'api_key', 'server_key', 'client_key', 'signature_secret_key', 'webhook_token',
            'sandbox_server_key', 'sandbox_client_key', 'sandbox_signature_secret_key',
            'production_server_key', 'production_client_key', 'production_signature_secret_key',
            'sandbox_api_key', 'production_api_key', 'sandbox_webhook_token', 'production_webhook_token',
            'staging_api_key', 'staging_webhook_token',
        ] as $secretKey) {
            if ($request->filled($secretKey)) {
                $newConfig[$secretKey] = $request->input($secretKey);
            }
        }

        $requestedMode = $request->input('credential_mode');
        if ($gateway->code === 'midtrans' && $requestedMode === 'staging') {
            return back()->withInput()->with('error', 'Midtrans hanya mendukung mode Sandbox atau Production.');
        }
        if (filled($requestedMode)) {
            $newConfig['credential_mode'] = $requestedMode;
            $newConfig['is_production'] = $requestedMode === 'production';
        }
        if ($gateway->code === 'flip' && $request->filled('staging_base_url')) {
            $newConfig['staging_base_url'] = rtrim($request->input('staging_base_url'), '/');
        }
        $newConfig = PaymentGateway::secureConfigForStorage($newConfig);

        $gateway->update([
            'name' => $request->name,
            'description' => $request->input('description', $gateway->description),
            'config' => $newConfig,
        ]);

        // Configuration edits must never change activation state.
        // Gateway activation is managed explicitly from the gateway dashboard.
        
        return redirect()
            ->route('admin.payment.gateway.show', $gateway)
            ->with('success', "Konfigurasi {$gateway->name} berhasil disimpan.");
    }

    public function destroy(PaymentGateway $gateway)
    {
        if (in_array($gateway->code, ['midtrans', 'flip', 'manual'], true)) {
            return back()->with('error', "Gateway sistem bawaan {$gateway->name} tidak dapat dihapus.");
        }

        if ($gateway->channels()->exists()) {
            return back()->with('warning', "Gateway {$gateway->name} masih memiliki channel. Nonaktifkan atau pindahkan channel terlebih dahulu.");
        }

        $name = $gateway->name;
        $gateway->delete();

        return redirect()
            ->route('admin.payment.gateway.index')
            ->with('success', "Payment Gateway {$name} berhasil dihapus.");
    }

    public function toggleActive(PaymentGateway $gateway)
    {
        if (!$gateway->is_active && $gateway->code !== 'manual' && !$gateway->isConfigured()) {
            return back()->with('error', 'Gateway belum memiliki kredensial wajib. Lengkapi konfigurasi terlebih dahulu.');
        }

        if (!$gateway->is_active && !in_array($gateway->code, ['midtrans', 'flip', 'manual'], true)) {
            return back()->with('error', 'Provider ini belum memiliki adapter pembayaran yang didukung.');
        }

        $gateway->update(['is_active' => !$gateway->is_active]);
        $status = $gateway->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Gateway {$gateway->name} berhasil {$status}.");
    }
}
