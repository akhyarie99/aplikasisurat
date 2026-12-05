<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('letter_templates', function (Blueprint $table) {
            $table->boolean('show_header')->default(true)->after('header_html');
            $table->boolean('show_footer')->default(true)->after('footer_html');
            $table->boolean('use_global_header')->default(true)->after('show_header');
            $table->boolean('use_global_footer')->default(true)->after('show_footer');
        });
    }

    public function down(): void
    {
        Schema::table('letter_templates', function (Blueprint $table) {
            $table->dropColumn(['show_header', 'show_footer', 'use_global_header', 'use_global_footer']);
        });
    }
};
