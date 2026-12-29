<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->timestamp('whatsapp_follow_up_attempted_at')->nullable()->after('expiration_reason');
            $table->timestamp('whatsapp_receipt_attempted_at')->nullable()->after('whatsapp_follow_up_attempted_at');
        });

        // Prevent a deployment from sending messages retroactively to existing
        // pending/settled transactions. Only transactions created after this
        // migration are eligible for the automated workflow.
        DB::table('pembayaran')->whereNull('whatsapp_follow_up_attempted_at')
            ->update(['whatsapp_follow_up_attempted_at' => now()]);
        DB::table('pembayaran')->where('transaction_status', 'settlement')
            ->whereNull('whatsapp_receipt_attempted_at')
            ->update(['whatsapp_receipt_attempted_at' => DB::raw('COALESCE(paid_at, updated_at, created_at)')]);
    }

    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->dropColumn([
                'whatsapp_follow_up_attempted_at',
                'whatsapp_receipt_attempted_at',
            ]);
        });
    }
};
