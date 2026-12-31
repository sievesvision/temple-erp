<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an event's public page shows: 'donate' (the donation page, as before) or
 * 'details' (event details and flyer only, with a "more details coming soon" note —
 * for announcing an event before donations / tickets open).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('public_page_mode', 20)->default('donate')->after('show_donation_summary');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('public_page_mode');
        });
    }
};
