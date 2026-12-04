<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispositions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('correspondence_id')->constrained('correspondences')->cascadeOnDelete();
            $table->foreignId('parent_disposition_id')->nullable()->constrained('dispositions')->nullOnDelete();
            $table->foreignId('from_user_id')->constrained('users');
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('instruction_type', 100);
            $table->text('notes')->nullable();
            $table->string('priority', 20)->default('biasa');
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('status', 40)->default('pending')->index();
            $table->unsignedInteger('escalation_level')->default(0);
            $table->timestamp('last_reminded_h3_at')->nullable();
            $table->timestamp('last_reminded_h1_at')->nullable();
            $table->timestamp('last_reminded_h0_at')->nullable();
            $table->timestamp('last_escalated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispositions');
    }
};
