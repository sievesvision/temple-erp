<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The colour scheme of an event's donation counter (/admin/events/{event}/pos).
     * Null means the classic temple maroon; 'navy' matches the tickets counter.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            if (!Schema::hasColumn('events', 'pos_theme')) {
                $table->string('pos_theme', 20)->nullable()->after('theme_enabled');
            }
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            if (Schema::hasColumn('events', 'pos_theme')) {
                $table->dropColumn('pos_theme');
            }
        });
    }
};
