<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The event's ticket design: template, logo, background and what each ticket shows
 * (see EventTicketDesign). Null = the default design.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('event_ticket_settings', 'ticket_design')) {
            Schema::table('event_ticket_settings', function (Blueprint $table) {
                $table->json('ticket_design')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('event_ticket_settings', 'ticket_design')) {
            Schema::table('event_ticket_settings', function (Blueprint $table) {
                $table->dropColumn('ticket_design');
            });
        }
    }
};
