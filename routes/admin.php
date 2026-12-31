<?php

use App\Models\Testimoni;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\admin\DashboardController;
use App\Http\Controllers\admin\UserController;
use App\Http\Controllers\admin\FilterController;
use App\Http\Controllers\admin\BeritaController;
use App\Http\Controllers\admin\PenggalangDanaController;
use App\Http\Controllers\admin\CampaignController;
use App\Http\Controllers\admin\TestimoniController;
use App\Http\Controllers\admin\KomentarController;
use App\Http\Controllers\admin\DonasiController;
use App\Http\Controllers\admin\FonnteMessageController;
use App\Http\Controllers\admin\PaymentGatewayController;
use App\Http\Controllers\admin\PaymentChannelController;
use App\Http\Controllers\admin\SyaratKetentuanController;
use App\Http\Controllers\admin\FaqController;
use App\Http\Controllers\admin\LegalitasController;
use App\Http\Controllers\admin\LaporanKeuanganController;

Route::middleware(['auth', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

        Route::get(
            '/dashboard',
            [DashboardController::class, 'index']
        )->name('dashboard');

        Route::resource('filter', FilterController::class)
            ->except(['show']);

        Route::resource('users', UserController::class)
            ->only(['index', 'edit', 'update', 'destroy']); // create/store tidak punya implementasi (sebelumnya 500)
        Route::patch('/users/{user}/verify-email', [UserController::class, 'verifyEmail'])
            ->name('users.verify-email');

        Route::resource('berita', BeritaController::class);
        Route::resource('komentar', KomentarController::class)
            ->only(['index', 'show', 'destroy']);

        Route::get(
            '/penggalang_dana',
            [PenggalangDanaController::class, 'index']
        )->name('penggalang_dana.index');
        Route::get(
            '/penggalang_dana/{penggalangDana}',
            [PenggalangDanaController::class, 'show']
        )->name('penggalang_dana.show');
        Route::delete(
            '/penggalang_dana/{penggalangDana}',
            [PenggalangDanaController::class, 'destroy']
        )->name('penggalang_dana.destroy');
        Route::patch(
            '/penggalang_dana/{penggalangDana}/approve',
            [PenggalangDanaController::class, 'approve']
        )->name('penggalang_dana.approve');
        Route::patch(
            '/penggalang_dana/{penggalangDana}/reject',
            [PenggalangDanaController::class, 'reject']
        )->name('penggalang_dana.reject');
        Route::patch('/penggalang_dana/{penggalangDana}/verify', [PenggalangDanaController::class, 'verify'])
            ->name('penggalang_dana.verify');
        Route::patch('/penggalang_dana/{penggalangDana}/unverify', [PenggalangDanaController::class, 'unverify'])
            ->name('penggalang_dana.unverify');

        // ==================== CAMPAIGN ROUTES ===================
        Route::prefix('campaign')->name('campaign.')->group(function () {

            // List & Detail
            Route::get('/', [CampaignController::class, 'index'])->name('index');
            Route::get('/custom-url', [CampaignController::class, 'customUrls'])->name('custom-url.index');
            Route::patch('/custom-url/{campaign}', [CampaignController::class, 'updateCustomUrl'])->name('custom-url.update');
            Route::delete('/custom-url/{campaign}', [CampaignController::class, 'destroyCustomUrl'])->name('custom-url.destroy');
            Route::patch('/{campaign}/hero', [CampaignController::class, 'updateHeroFeature'])->name('hero.update');
            Route::get('/{campaign}', [CampaignController::class, 'show'])->name('show');
            Route::delete('/{campaign}', [CampaignController::class, 'destroy'])->name('destroy');

            // ============================================
            // APPROVAL ROUTES - TAMBAHKAN INI!
            // ============================================
            Route::post('/{campaign}/approve', [CampaignController::class, 'approve'])->name('approve');
            Route::post('/{campaign}/reject', [CampaignController::class, 'reject'])->name('reject');
            Route::post('/{campaign}/unapprove', [CampaignController::class, 'unapprove'])->name('unapprove');
        });

        Route::get('/fundraisers', [CampaignController::class, 'fundraisers'])->name('fundraiser.index');
        Route::get('/fundraisers/export', [CampaignController::class, 'exportFundraisers'])->name('fundraiser.export');
        Route::patch('/fundraiser/{fundraiser}/status', [CampaignController::class, 'updateFundraiserStatus'])->name('fundraiser.status.update');
        Route::delete('/fundraiser/{fundraiser}', [CampaignController::class, 'destroyFundraiser'])->name('fundraiser.destroy');
        Route::patch('/fundraiser/{fundraiser}/alias', [CampaignController::class, 'updateFundraiserAlias'])
            ->name('fundraiser.alias.update');

        Route::resource('testimoni', TestimoniController::class);

        Route::resource('syarat-ketentuan', SyaratKetentuanController::class)
            ->except(['show']);
        Route::resource('faq', FaqController::class)
            ->except(['show']);

        // Legalitas
        Route::patch('legalitas/{legalita}/toggle', [LegalitasController::class, 'toggleActive'])->name('legalitas.toggle');
        Route::resource('legalitas', LegalitasController::class)->except(['show']);

        // Laporan Keuangan
        Route::patch('laporan-keuangan/{laporan_keuangan}/toggle', [LaporanKeuanganController::class, 'toggleActive'])->name('laporan-keuangan.toggle');
        Route::resource('laporan-keuangan', LaporanKeuanganController::class)->except(['show']);

        Route::get('donasi/export', [DonasiController::class, 'export'])->name('donasi.export');
        Route::get('donasi/export-rnd', [DonasiController::class, 'exportResearch'])->name('donasi.export-research');
        Route::patch('donasi/{donasi}/whatsapp/follow-up', [DonasiController::class, 'updateWhatsAppFollowUp'])->name('donasi.whatsapp.follow-up');
        Route::post('donasi/{donasi}/whatsapp', [DonasiController::class, 'sendWhatsApp'])
            ->middleware('throttle:10,1')
            ->name('donasi.whatsapp.send');
        Route::patch('donasi/{donasi}/approve-manual', [DonasiController::class, 'approveManual'])->name('donasi.approve-manual');
        Route::patch('donasi/{donasi}/reject-manual', [DonasiController::class, 'rejectManual'])->name('donasi.reject-manual');
        Route::patch('donasi/{donasi}/expire-manual', [DonasiController::class, 'expireManual'])->name('donasi.expire-manual');
        Route::patch('donasi/{donasi}/confirm-funds-received', [DonasiController::class, 'confirmFundsReceived'])
            ->name('donasi.confirm-funds-received');
        Route::resource('donasi', DonasiController::class)->only(['index', 'show', 'destroy']);
        Route::get('donasi/whatsapp-history', [FonnteMessageController::class, 'index'])->name('donasi.whatsapp-history');

        // ==================== PAYMENT MANAGEMENT ====================
        Route::prefix('payment')->name('payment.')->group(function () {

            // Payment Gateway (CRUD + toggle status + config)
            Route::get('/gateway', [PaymentGatewayController::class, 'index'])
                ->name('gateway.index');
            Route::get('/gateway/{gateway}', [PaymentGatewayController::class, 'show'])
                ->name('gateway.show');
            Route::post('/gateway/{gateway}/credentials/reveal', [PaymentGatewayController::class, 'revealCredential'])
                ->middleware('throttle:6,1')
                ->name('gateway.credentials.reveal');
            Route::post('/gateway', [PaymentGatewayController::class, 'store'])
                ->name('gateway.store');
            Route::put('/gateway/{gateway}', [PaymentGatewayController::class, 'update'])
                ->name('gateway.update');
            Route::delete('/gateway/{gateway}', [PaymentGatewayController::class, 'destroy'])
                ->name('gateway.destroy');
            Route::patch('/gateway/{gateway}/toggle', [PaymentGatewayController::class, 'toggleActive'])
                ->name('gateway.toggle');
            Route::post('/gateway/{gateway}/methods', [PaymentGatewayController::class, 'registerMethod'])
                ->name('gateway.methods.store');

            // Payment Channel (CRUD + sort + toggle + batch)
            Route::post('/channel/batch', [PaymentChannelController::class, 'batchUpdate'])
                ->name('channel.batch');
            Route::resource('channel', PaymentChannelController::class)->except(['show']);
            Route::patch('/channel/sort', [PaymentChannelController::class, 'updateSort'])
                ->name('channel.sort');
            Route::patch('/channel/{channel}/toggle', [PaymentChannelController::class, 'toggleActive'])
                ->name('channel.toggle');
            Route::patch('/channel/{channel}/routing', [PaymentChannelController::class, 'updateRouting'])
                ->name('channel.routing');
        });
    });
