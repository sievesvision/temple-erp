<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which Stripe account an event's online ticket sales are paid into (null = main), and
 * which account each order was actually charged on, so refunds and checks go there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('event_ticket_settings', 'stripe_account')) {
            Schema::table('event_ticket_settings', function (Blueprint $table) {
                $table->string('stripe_account', 30)->nullable();
            });
        }
        if (!Schema::hasColumn('event_ticket_orders', 'stripe_account')) {
            Schema::table('event_ticket_orders', function (Blueprint $table) {
                $table->string('stripe_account', 30)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['event_ticket_settings', 'event_ticket_orders'] as $t) {
            if (Schema::hasColumn($t, 'stripe_account')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->dropColumn('stripe_account');
                });
            }
        }
    }
};
