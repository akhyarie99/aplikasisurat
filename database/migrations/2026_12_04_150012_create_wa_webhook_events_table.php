<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_name', 80);
            $table->string('tenant_id', 50)->nullable();
            $table->string('sender_phone', 30)->nullable();
            $table->string('payload_hash', 64)->unique();
            $table->longText('raw_payload');
            $table->timestamp('processed_at')->nullable();
            $table->string('processing_status', 30)->default('pending')->index();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_webhook_events');
    }
};
