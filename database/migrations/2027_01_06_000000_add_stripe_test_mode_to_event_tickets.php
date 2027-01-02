<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets one event's online ticket sales run on Stripe's test (sandbox) keys while the rest
 * of the site stays live, and records which mode each order was charged in, so checks and
 * refunds go to the same mode.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('event_ticket_settings', 'stripe_test_mode')) {
            Schema::table('event_ticket_settings', function (Blueprint $table) {
                $table->boolean('stripe_test_mode')->default(false);
            });
        }
        if (!Schema::hasColumn('event_ticket_orders', 'stripe_mode')) {
            Schema::table('event_ticket_orders', function (Blueprint $table) {
                $table->string('stripe_mode', 4)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('event_ticket_settings', 'stripe_test_mode')) {
            Schema::table('event_ticket_settings', fn (Blueprint $t) => $t->dropColumn('stripe_test_mode'));
        }
        if (Schema::hasColumn('event_ticket_orders', 'stripe_mode')) {
            Schema::table('event_ticket_orders', fn (Blueprint $t) => $t->dropColumn('stripe_mode'));
        }
    }
};
