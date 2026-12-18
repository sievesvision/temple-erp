<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One-off closures of the pooja booking calendar (a festival day, a lunch hour, a priest
 * away for an afternoon). The weekly pattern of open slots lives in the
 * booking_weekly_slots setting; this table only holds the exceptions to it. See
 * App\Services\BookingSlots.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('booking_blocks')) {
            return;
        }

        Schema::create('booking_blocks', function (Blueprint $table) {
            $table->id();
            $table->date('start_date');
            $table->date('end_date');
            // Both null = the whole day.
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            // Null = every priest (the slot is closed); set = only that priest is away.
            $table->string('priest_id', 50)->nullable();
            $table->string('reason', 255);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_blocks');
    }
};
