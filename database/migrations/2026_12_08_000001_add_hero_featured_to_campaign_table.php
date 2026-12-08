<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign', function (Blueprint $table) {
            $table->boolean('is_featured_hero')->default(false)->index();
            $table->unsignedSmallInteger('hero_sort_order')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('campaign', function (Blueprint $table) {
            $table->dropIndex(['is_featured_hero']);
            $table->dropColumn(['is_featured_hero', 'hero_sort_order']);
        });
    }
};
