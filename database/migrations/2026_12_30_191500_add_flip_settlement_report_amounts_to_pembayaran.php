<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->unsignedBigInteger('flip_transaction_fee')->nullable()->after('flip_settlement_checked_at');
            $table->unsignedBigInteger('flip_net_amount')->nullable()->after('flip_transaction_fee');
            $table->string('flip_reference_id', 100)->nullable()->after('flip_net_amount')->index();
            $table->string('flip_payment_transaction_id', 100)->nullable()->after('flip_reference_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->dropIndex(['flip_reference_id']);
            $table->dropIndex(['flip_payment_transaction_id']);
            $table->dropColumn([
                'flip_transaction_fee',
                'flip_net_amount',
                'flip_reference_id',
                'flip_payment_transaction_id',
            ]);
        });
    }
};
