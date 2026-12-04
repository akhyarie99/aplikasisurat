<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('correspondence_id')->constrained('correspondences')->cascadeOnDelete();
            $table->foreignId('disposition_id')->nullable()->constrained('dispositions')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('action_note');
            $table->unsignedTinyInteger('progress_percent')->default(0);
            $table->string('attachment_path')->nullable();
            $table->timestamp('next_followup_at')->nullable()->index();
            $table->timestamp('followup_reminded_at')->nullable();
            $table->string('source', 30)->default('web'); // web, wa_webhook, email
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_ups');
    }
};
