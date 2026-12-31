<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fonnte_messages', function (Blueprint $table) {
            $table->id();
            $table->string('message_id', 120)->nullable()->unique();
            $table->string('provider_state_id', 120)->nullable()->index();
            $table->unsignedBigInteger('payment_id')->nullable()->index();
            $table->string('direction', 12)->default('outbound')->index();
            $table->string('target', 40)->nullable();
            $table->longText('message')->nullable();
            $table->string('status', 40)->nullable();
            $table->string('state', 120)->nullable();
            $table->string('delivery_status', 20)->default('unknown')->index();
            $table->timestamp('requested_at')->nullable()->index();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->string('message_type', 40)->nullable();
            $table->string('schedule', 120)->nullable();
            $table->text('url')->nullable();
            $table->string('recurring', 40)->nullable();
            $table->string('source', 20)->default('webhook');
            $table->timestamps();

            $table->index(['direction', 'requested_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fonnte_messages');
    }
};
