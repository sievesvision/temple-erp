<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How many days back counter staff (pos-level coordinators) can see this event's
     * transactions on the donation counter. Event admins set it; 7 days by default.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            if (!Schema::hasColumn('events', 'pos_history_days')) {
                $table->unsignedSmallInteger('pos_history_days')->default(7)->after('pos_theme');
            }
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            if (Schema::hasColumn('events', 'pos_history_days')) {
                $table->dropColumn('pos_history_days');
            }
        });
    }
};
