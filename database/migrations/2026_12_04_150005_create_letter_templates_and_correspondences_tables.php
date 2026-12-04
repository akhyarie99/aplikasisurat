<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('letter_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->longText('header_html')->nullable();
            $table->longText('body_template');
            $table->longText('footer_html')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('correspondences', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->index(); // incoming, outgoing
            $table->string('agenda_number')->nullable()->unique();
            $table->string('letter_number')->nullable()->index();
            $table->string('subject');
            $table->text('summary')->nullable();
            $table->longText('body_html')->nullable();
            $table->foreignId('template_id')->nullable()->constrained('letter_templates')->nullOnDelete();
            $table->date('letter_date')->nullable();
            $table->date('received_date')->nullable();
            $table->string('classification_code', 50)->nullable()->index();
            $table->string('priority', 20)->default('biasa')->index(); // biasa, penting, segera, rahasia
            $table->string('status', 40)->default('draft')->index();
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('target_leader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('parent_letter_id')->nullable()->constrained('correspondences')->nullOnDelete();
            $table->string('file_path')->nullable();
            $table->string('verification_token', 100)->nullable()->unique();
            $table->string('retention_status', 20)->default('active'); // active, inactive
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('leader_read_at')->nullable();
            $table->timestamp('leader_reminded_4h_at')->nullable();
            $table->timestamp('leader_reminded_24h_at')->nullable();
            $table->timestamp('sla_due_at')->nullable()->index();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'])) {
                $table->fullText(['subject', 'summary']);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('correspondences');
        Schema::dropIfExists('letter_templates');
    }
};
