<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('campaign', 'default_quantity')) {
            Schema::table('campaign', function (Blueprint $table) {
                $table->unsignedTinyInteger('default_quantity')->default(1);
            });
        }

        if (!Schema::hasColumn('donasi', 'package_quantity')) {
            Schema::table('donasi', function (Blueprint $table) {
                $table->unsignedTinyInteger('package_quantity')->default(1);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('donasi', 'package_quantity')) {
            Schema::table('donasi', function (Blueprint $table) {
                $table->dropColumn('package_quantity');
            });
        }

        if (Schema::hasColumn('campaign', 'default_quantity')) {
            Schema::table('campaign', function (Blueprint $table) {
                $table->dropColumn('default_quantity');
            });
        }
    }
};
