<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Donations can be switched off for an event (e.g. a ticketed fundraiser). Off: no new
 * donations from the public page, the counter, kiosks or the portal, and the public event
 * page opens the ticket page instead (or details only when tickets are off too).
 * Existing donations are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('events', 'donations_enabled')) {
            Schema::table('events', function (Blueprint $table) {
                $table->boolean('donations_enabled')->default(true);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('events', 'donations_enabled')) {
            Schema::table('events', fn (Blueprint $t) => $t->dropColumn('donations_enabled'));
        }
    }
};
