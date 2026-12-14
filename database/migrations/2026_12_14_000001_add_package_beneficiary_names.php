<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('campaign', 'enable_nama_pekurban')) {
            Schema::table('campaign', function (Blueprint $table) {
                $table->boolean('enable_nama_pekurban')->default(false);
            });
        }

        if (!Schema::hasTable('donasi_pekurban')) {
            Schema::create('donasi_pekurban', function (Blueprint $table) {
                $table->id();
                $table->foreignId('donasi_id')->constrained('donasi')->cascadeOnDelete();
                $table->unsignedTinyInteger('urutan');
                $table->string('nama_pekurban', 100);
                $table->timestamps();
                $table->unique(['donasi_id', 'urutan']);
            });

            return;
        }

        foreach (['donasi_id', 'urutan', 'nama_pekurban', 'created_at', 'updated_at'] as $column) {
            if (!Schema::hasColumn('donasi_pekurban', $column)) {
                throw new RuntimeException("Existing donasi_pekurban table is missing required column: {$column}");
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('donasi_pekurban')) {
            if (DB::table('donasi_pekurban')->exists()) {
                throw new RuntimeException('Cannot remove beneficiary names while donation records still reference them.');
            }

            Schema::drop('donasi_pekurban');
        }

        if (Schema::hasColumn('campaign', 'enable_nama_pekurban')) {
            if (DB::table('campaign')->where('enable_nama_pekurban', true)->exists()) {
                throw new RuntimeException('Cannot remove the beneficiary-name feature flag while campaigns use it.');
            }

            Schema::table('campaign', function (Blueprint $table) {
                $table->dropColumn('enable_nama_pekurban');
            });
        }
    }
};
