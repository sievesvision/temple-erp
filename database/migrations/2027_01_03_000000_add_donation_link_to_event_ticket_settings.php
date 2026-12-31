<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A "Donate" link on the ticket page (e.g. to another event's donation page), for events
 * that don't take donations with the ticket order itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_ticket_settings', function (Blueprint $table) {
            $table->string('donation_link', 500)->nullable()->after('donation_addon_label');
        });
    }

    public function down(): void
    {
        Schema::table('event_ticket_settings', function (Blueprint $table) {
            $table->dropColumn('donation_link');
        });
    }
};
