<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->string('flip_settlement_status', 50)->nullable();
            $table->timestamp('flip_settlement_at')->nullable();
            $table->timestamp('flip_settlement_checked_at')->nullable();
            $table->timestamp('funds_received_at')->nullable();
            $table->foreignId('funds_received_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->dropForeign(['funds_received_by']);
            $table->dropColumn([
                'flip_settlement_status',
                'flip_settlement_at',
                'flip_settlement_checked_at',
                'funds_received_at',
                'funds_received_by',
            ]);
        });
    }
};
