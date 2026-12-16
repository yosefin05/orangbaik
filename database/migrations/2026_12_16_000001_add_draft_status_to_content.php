<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('berita', function (Blueprint $table) {
            $table->string('status', 20)->default('published')->index();
            $table->string('thumbnail')->nullable()->change();
            $table->text('isi')->nullable()->change();
        });

        Schema::table('campaign_update', function (Blueprint $table) {
            $table->string('status', 20)->default('published')->index();
            $table->text('isi_update')->nullable()->change();
        });

        Schema::table('campaign', function (Blueprint $table) {
            $table->string('publication_status', 20)->default('published')->index();
            $table->string('thumbnail')->nullable()->change();
            $table->text('deskripsi')->nullable()->change();
            $table->date('tanggal_mulai')->nullable()->change();
            $table->unsignedBigInteger('target_donasi')->nullable()->change();
            $table->foreignId('kategori_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('campaign_update', function (Blueprint $table) {
            $table->text('isi_update')->nullable(false)->change();
            $table->dropIndex(['status']);
            $table->dropColumn('status');
        });

        Schema::table('berita', function (Blueprint $table) {
            $table->string('thumbnail')->nullable(false)->change();
            $table->text('isi')->nullable(false)->change();
            $table->dropIndex(['status']);
            $table->dropColumn('status');
        });

        Schema::table('campaign', function (Blueprint $table) {
            $table->dropIndex(['publication_status']);
            $table->dropColumn('publication_status');
            $table->string('thumbnail')->nullable(false)->change();
            $table->text('deskripsi')->nullable(false)->change();
            $table->date('tanggal_mulai')->nullable(false)->change();
            $table->unsignedBigInteger('target_donasi')->nullable(false)->change();
            $table->foreignId('kategori_id')->nullable(false)->change();
        });

    }
};
