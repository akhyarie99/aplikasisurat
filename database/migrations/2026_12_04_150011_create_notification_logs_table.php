<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key')->unique();
            $table->string('channel', 20); // wa, email
            $table->string('recipient');
            $table->string('event_type', 80);
            $table->foreignId('correspondence_id')->nullable()->constrained('correspondences')->nullOnDelete();
            $table->longText('payload_json');
            $table->string('provider_message_id')->nullable();
            $table->string('status', 20)->default('queued')->index(); // queued, sent, failed
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
