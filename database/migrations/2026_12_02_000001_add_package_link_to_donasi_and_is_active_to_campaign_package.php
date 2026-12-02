<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive & backward-compatible:
 * - donasi.campaign_package_id (nullable): package yang dipilih donatur. Donasi lama/reguler tetap NULL.
 * - campaign_package.is_active (default true): package yang pernah dipakai donasi dinonaktifkan,
 *   bukan dihapus, sehingga riwayat tetap utuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('campaign_package', 'is_active')) {
            Schema::table('campaign_package', function (Blueprint $table) {
                $table->boolean('is_active')->default(true)->after('gambar');
            });
        }

        if (!Schema::hasColumn('donasi', 'campaign_package_id')) {
            Schema::table('donasi', function (Blueprint $table) {
                $table->foreignId('campaign_package_id')
                    ->nullable()
                    ->after('campaign_id')
                    ->constrained('campaign_package')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('donasi', 'campaign_package_id')) {
            Schema::table('donasi', function (Blueprint $table) {
                $table->dropConstrainedForeignId('campaign_package_id');
            });
        }

        if (Schema::hasColumn('campaign_package', 'is_active')) {
            Schema::table('campaign_package', function (Blueprint $table) {
                $table->dropColumn('is_active');
            });
        }
    }
};
