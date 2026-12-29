<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donasi', function (Blueprint $table) {
            $table->boolean('is_anonim_doa')->default(false)->after('is_anonim');
        });

        Schema::create('donasi_doa_likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donasi_id')->constrained('donasi')->cascadeOnDelete();
            $table->char('visitor_key', 64);
            $table->timestamps();
            $table->unique(['donasi_id', 'visitor_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donasi_doa_likes');

        Schema::table('donasi', function (Blueprint $table) {
            $table->dropColumn('is_anonim_doa');
        });
    }
};
