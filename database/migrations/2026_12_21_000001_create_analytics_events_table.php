<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * First-party analytics. Additive: tidak mengubah tabel bisnis yang sudah ada.
 * Tidak ada IP, email, nomor telepon, nama donatur, atau user_id pada tabel ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 40);
            // HMAC pseudonim dari cookie first-party; bukan identitas akun/donatur.
            $table->string('visitor_id', 64)->nullable();
            $table->string('session_id', 64)->nullable();
            // Tanpa foreign key: histori analytics tidak boleh menghalangi/ikut terhapus oleh operasi bisnis.
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->unsignedBigInteger('pembayaran_id')->nullable();
            $table->string('path', 191)->nullable();
            $table->string('referrer_host', 120)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();

            // Event server-side (checkout/bukti/settlement) hanya boleh satu kali per pembayaran.
            $table->unique(['event_type', 'pembayaran_id'], 'analytics_events_type_payment_unique');
            $table->index(['event_type', 'occurred_at'], 'analytics_events_type_time_idx');
            $table->index(['campaign_id', 'event_type', 'occurred_at'], 'analytics_events_campaign_idx');
            $table->index(['visitor_id', 'occurred_at'], 'analytics_events_visitor_idx');
            $table->index('session_id', 'analytics_events_session_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_events');
    }
};
