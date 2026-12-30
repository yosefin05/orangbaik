<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->json('whatsapp_message_ids')->nullable();
            $table->string('whatsapp_delivery_status', 20)->default('not_sent');
            $table->string('whatsapp_delivery_state', 80)->nullable();
            $table->timestamp('whatsapp_sent_at')->nullable();
            $table->timestamp('whatsapp_delivered_at')->nullable();
            $table->timestamp('whatsapp_read_at')->nullable();
            $table->timestamp('whatsapp_replied_at')->nullable();
            $table->timestamp('whatsapp_followed_up_at')->nullable();
            $table->unsignedBigInteger('whatsapp_followed_up_by')->nullable();
            $table->index('whatsapp_delivery_status');
            $table->index('whatsapp_followed_up_at');
        });
    }

    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->dropIndex(['whatsapp_delivery_status']);
            $table->dropIndex(['whatsapp_followed_up_at']);
            $table->dropColumn(['whatsapp_message_ids', 'whatsapp_delivery_status', 'whatsapp_delivery_state', 'whatsapp_sent_at', 'whatsapp_delivered_at', 'whatsapp_read_at', 'whatsapp_replied_at', 'whatsapp_followed_up_at', 'whatsapp_followed_up_by']);
        });
    }
};
