<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Event ticketing — selling tickets for a specific Event (a fundraising dinner, a cultural
 * night), online and at the counter, with paper ticket books and door check-in.
 *
 * Deliberately a separate set of tables from the temple-wide ticket catalog (tickets /
 * ticket_orders, used for archana and pooja stubs) and from donations: nothing that reads
 * those tables — till settlements, donation totals, receipts, reports — ever sees an event
 * ticket, so turning tickets on for an event can't change any existing figure.
 */
return new class extends Migration
{
    public function up(): void
    {
        // One row per event that has ticketing configured.
        Schema::create('event_ticket_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->unique();
            $table->boolean('enabled')->default(false);
            $table->boolean('online_sales')->default(true);
            $table->boolean('counter_sales')->default(true);
            $table->dateTime('sales_open_at')->nullable();
            $table->dateTime('sales_close_at')->nullable();
            // Total seats for the whole event (null = no overall limit).
            $table->unsignedInteger('capacity')->nullable();
            $table->string('sold_out_action', 20)->default('closed'); // closed | waitlist
            $table->unsignedSmallInteger('max_per_order')->default(20);
            // Stripe Checkout sessions can't expire sooner than 30 minutes.
            $table->unsignedSmallInteger('hold_minutes')->default(30);
            $table->string('fee_mode', 10)->default('buyer'); // buyer | absorb
            $table->decimal('fee_percent', 5, 2)->default(1.75);
            $table->decimal('fee_fixed', 8, 2)->default(0.30);
            $table->string('fee_label', 60)->default('Card processing fee');
            $table->string('attendee_names', 10)->default('booking'); // booking | each
            $table->boolean('require_mobile')->default(false);
            $table->boolean('donation_addon')->default(false);
            $table->string('donation_addon_label', 120)->nullable();
            $table->text('refund_policy')->nullable();
            $table->text('terms')->nullable();
            $table->text('confirmation_message')->nullable();
            $table->string('ticket_note', 255)->nullable();
            $table->string('ticket_color', 20)->nullable();
            $table->json('counter_payment_methods')->nullable();
            $table->string('seating_mode', 20)->default('general'); // general (layout later)
            $table->string('reference_prefix', 8)->nullable();
            $table->timestamps();

            $table->foreign('event_id')->references('event_id')->on('events')->cascadeOnDelete();
        });

        Schema::create('event_ticket_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->index();
            $table->string('name');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->string('status', 20)->default('Active');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('event_id')->references('event_id')->on('events')->cascadeOnDelete();
        });

        Schema::create('event_ticket_types', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->index();
            $table->unsignedBigInteger('session_id')->nullable(); // null = every session
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('category', 100)->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->decimal('early_bird_price', 10, 2)->nullable();
            $table->dateTime('early_bird_until')->nullable();
            // How many seats one ticket occupies (a family ticket = 4) and what each seat is
            // called on the tickets ("Adult,Adult,Child,Child").
            $table->unsignedSmallInteger('seats_per_ticket')->default(1);
            $table->string('seat_labels', 255)->nullable();
            $table->unsignedInteger('quantity_limit')->nullable();
            $table->unsignedSmallInteger('min_per_order')->default(1);
            $table->unsignedSmallInteger('max_per_order')->nullable();
            $table->dateTime('sales_start_at')->nullable();
            $table->dateTime('sales_end_at')->nullable();
            $table->string('channel', 10)->default('both'); // both | online | counter
            $table->boolean('hidden')->default(false); // only shown with a promo code
            $table->string('color', 20)->nullable();
            $table->string('status', 20)->default('Active');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('event_id')->references('event_id')->on('events')->cascadeOnDelete();
            $table->foreign('session_id')->references('id')->on('event_ticket_sessions')->nullOnDelete();
        });

        Schema::create('event_ticket_promo_codes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id');
            $table->string('code', 40);
            $table->string('description', 255)->nullable();
            $table->string('discount_type', 10)->default('percent'); // percent | amount | none
            $table->decimal('discount_value', 10, 2)->default(0);
            $table->json('applies_to')->nullable(); // ticket type ids; null = all
            $table->json('unlocks')->nullable();    // hidden ticket type ids it reveals
            $table->unsignedInteger('max_uses')->nullable();
            $table->dateTime('valid_from')->nullable();
            $table->dateTime('valid_until')->nullable();
            $table->string('status', 20)->default('Active');
            $table->timestamps();

            $table->unique(['event_id', 'code']);
            $table->foreign('event_id')->references('event_id')->on('events')->cascadeOnDelete();
        });

        Schema::create('event_ticket_questions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->index();
            $table->string('label', 255);
            $table->string('field_type', 10)->default('text'); // text | textarea | select | yesno
            $table->text('options')->nullable(); // one per line, for select
            $table->boolean('required')->default(false);
            $table->string('applies_to', 10)->default('booking'); // booking | attendee
            $table->string('status', 20)->default('Active');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('event_id')->references('event_id')->on('events')->cascadeOnDelete();
        });

        Schema::create('event_ticket_books', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->index();
            $table->unsignedBigInteger('session_id')->nullable();
            $table->unsignedBigInteger('ticket_type_id')->nullable();
            $table->string('label', 60);
            $table->unsignedSmallInteger('ticket_count');
            $table->string('status', 20)->default('unissued'); // unissued | issued | returned
            $table->string('issued_to', 255)->nullable();
            $table->string('issued_to_mobile', 30)->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->unsignedBigInteger('returned_by')->nullable();
            $table->decimal('cash_received', 10, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('event_id')->references('event_id')->on('events')->cascadeOnDelete();
            $table->foreign('ticket_type_id')->references('id')->on('event_ticket_types')->nullOnDelete();
        });

        Schema::create('event_ticket_settlements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->index();
            $table->decimal('expected_cash', 10, 2)->default(0);
            $table->decimal('counted_cash', 10, 2)->default(0);
            $table->decimal('variance', 10, 2)->default(0);
            $table->decimal('amount_banked', 10, 2)->default(0);
            $table->text('note')->nullable();
            $table->unsignedInteger('order_count')->default(0);
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->timestamps();

            $table->foreign('event_id')->references('event_id')->on('events')->cascadeOnDelete();
        });

        Schema::create('event_ticket_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->index();
            $table->unsignedBigInteger('session_id')->nullable();
            $table->string('reference', 30)->unique();
            $table->string('access_token', 64);
            // Held (online, awaiting payment) | Paid | Cancelled | Refunded | Expired
            $table->string('status', 20)->default('Held')->index();
            $table->string('channel', 10)->default('online'); // online | counter | book | comp
            $table->string('customer_name')->nullable();
            $table->string('email')->nullable();
            $table->string('mobile', 30)->nullable();
            $table->string('payment_method', 30)->nullable();
            $table->string('transaction_id')->nullable();
            $table->string('stripe_session_id')->nullable()->index();
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->decimal('discount_amount', 10, 2)->default(0);
            $table->decimal('fee_amount', 10, 2)->default(0);
            $table->decimal('donation_amount', 10, 2)->default(0);
            $table->decimal('total_amount', 10, 2)->default(0);
            $table->decimal('refunded_amount', 10, 2)->default(0);
            $table->unsignedBigInteger('promo_code_id')->nullable();
            $table->string('promo_code', 40)->nullable();
            $table->json('answers')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('hold_expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->unsignedBigInteger('sold_by')->nullable();
            $table->unsignedBigInteger('book_id')->nullable();
            // The guest donation recorded for a "add a donation" amount, if any.
            $table->unsignedBigInteger('donation_record_id')->nullable();
            $table->unsignedBigInteger('settlement_id')->nullable();
            $table->timestamps();

            $table->foreign('event_id')->references('event_id')->on('events')->cascadeOnDelete();
            $table->foreign('session_id')->references('id')->on('event_ticket_sessions')->nullOnDelete();
            $table->foreign('sold_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('book_id')->references('id')->on('event_ticket_books')->nullOnDelete();
            $table->foreign('settlement_id')->references('id')->on('event_ticket_settlements')->nullOnDelete();
        });

        Schema::create('event_ticket_order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('ticket_type_id')->nullable();
            $table->string('ticket_name');
            $table->decimal('unit_price', 10, 2);
            $table->unsignedInteger('quantity');
            $table->unsignedSmallInteger('seats_per_ticket')->default(1);
            $table->decimal('line_total', 10, 2);
            $table->timestamps();

            $table->foreign('order_id')->references('id')->on('event_ticket_orders')->cascadeOnDelete();
            $table->foreign('ticket_type_id')->references('id')->on('event_ticket_types')->nullOnDelete();
        });

        // One per ticket sold (or pre-printed in a book). A family ticket is one pass with
        // four seats; each seat is an attendee row with its own QR code.
        Schema::create('event_ticket_passes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->index();
            $table->unsignedBigInteger('session_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->unsignedBigInteger('order_item_id')->nullable();
            $table->unsignedBigInteger('ticket_type_id')->nullable();
            $table->unsignedBigInteger('book_id')->nullable()->index();
            $table->string('pass_number', 30)->unique();
            $table->string('token', 40)->unique();
            $table->string('status', 10)->default('valid'); // unsold (in a book) | valid | void
            $table->unsignedSmallInteger('seats')->default(1);
            $table->timestamps();

            $table->foreign('event_id')->references('event_id')->on('events')->cascadeOnDelete();
            $table->foreign('order_id')->references('id')->on('event_ticket_orders')->nullOnDelete();
            $table->foreign('ticket_type_id')->references('id')->on('event_ticket_types')->nullOnDelete();
            $table->foreign('book_id')->references('id')->on('event_ticket_books')->nullOnDelete();
        });

        Schema::create('event_ticket_attendees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pass_id')->index();
            $table->unsignedBigInteger('event_id')->index();
            $table->unsignedSmallInteger('seat_no')->default(1);
            $table->string('seat_label', 60)->nullable();
            $table->string('attendee_name')->nullable();
            $table->json('answers')->nullable();
            $table->string('token', 40)->unique();
            // Reserved for a seat map later (section/table/seat).
            $table->string('seat_ref', 60)->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->unsignedBigInteger('checked_in_by')->nullable();
            $table->timestamps();

            $table->foreign('pass_id')->references('id')->on('event_ticket_passes')->cascadeOnDelete();
        });

        Schema::create('event_ticket_waitlist', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->index();
            $table->unsignedBigInteger('session_id')->nullable();
            $table->unsignedBigInteger('ticket_type_id')->nullable();
            $table->string('name');
            $table->string('email');
            $table->string('mobile', 30)->nullable();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->string('status', 20)->default('waiting'); // waiting | offered | booked | removed
            $table->timestamp('offered_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('event_id')->references('event_id')->on('events')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_ticket_waitlist');
        Schema::dropIfExists('event_ticket_attendees');
        Schema::dropIfExists('event_ticket_passes');
        Schema::dropIfExists('event_ticket_order_items');
        Schema::dropIfExists('event_ticket_orders');
        Schema::dropIfExists('event_ticket_settlements');
        Schema::dropIfExists('event_ticket_books');
        Schema::dropIfExists('event_ticket_questions');
        Schema::dropIfExists('event_ticket_promo_codes');
        Schema::dropIfExists('event_ticket_types');
        Schema::dropIfExists('event_ticket_sessions');
        Schema::dropIfExists('event_ticket_settings');
    }
};
