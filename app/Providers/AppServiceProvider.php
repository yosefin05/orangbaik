<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Gate;
use App\View\Composers\AdminNotificationComposer;
use App\Models\Penggalang_Dana;
use App\Policies\PenggalangDanaPolicy;
use App\Models\Pembayaran;
use App\Observers\PembayaranAnalyticsObserver;
use App\Http\Middleware\TrackPublicTraffic;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Penggalang_Dana::class, PenggalangDanaPolicy::class);

        if (app()->environment('production', 'staging')) {
            URL::forceScheme('https');
            request()->server->set('HTTPS', 'on');
        }

        Pembayaran::observe(PembayaranAnalyticsObserver::class);

        // Didaftarkan di sini, bukan di bootstrap/app.php: file itu milik www di server
        // sehingga user deploy tidak bisa menimpanya.
        $this->app[\Illuminate\Contracts\Http\Kernel::class]->appendMiddlewareToGroup('web', TrackPublicTraffic::class);
        $this->app[\Illuminate\Contracts\Http\Kernel::class]->appendMiddlewareToGroup('web', \App\Http\Middleware\LiveNavigation::class);

        View::composer('layouts.admin', AdminNotificationComposer::class);

        app()->setLocale('id');
    }
}