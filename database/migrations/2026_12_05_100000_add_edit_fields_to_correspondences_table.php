<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('correspondences', function (Blueprint $table) {
            $table->longText('body_content')->nullable()->after('body_html');
            $table->boolean('show_header')->nullable()->after('template_id');
            $table->boolean('show_footer')->nullable()->after('show_header');
        });
    }

    public function down(): void
    {
        Schema::table('correspondences', function (Blueprint $table) {
            $table->dropColumn(['body_content', 'show_header', 'show_footer']);
        });
    }
};
