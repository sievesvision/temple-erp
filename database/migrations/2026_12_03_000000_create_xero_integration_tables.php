<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finance › Xero — additive tables only; nothing existing changes. This system stays the
 * record of every transaction; Xero gets accounting summaries.
 *
 *   xero_connections        the temple's Xero organisation and its (encrypted) tokens
 *   xero_account_mappings   each category / method / clearing account → Xero account + tax
 *   xero_sync_batches       one preview-approve-send run
 *   xero_sync_items         one source record (or daily summary line) per batch; the unique
 *                           key stops anything being sent twice
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('xero_connections', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('tenant_name')->nullable();
            $table->text('access_token')->nullable();   // encrypted
            $table->text('refresh_token')->nullable();  // encrypted
            $table->timestamp('token_expires_at')->nullable();
            $table->string('scopes')->nullable();
            $table->string('status', 20)->default('not_connected'); // not_connected | connected | expired | error
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('xero_account_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('label');
            $table->string('group', 20);                 // income | clearing | other
            $table->string('account_code', 20)->nullable();
            $table->string('account_name')->nullable();
            $table->string('tax_type', 40)->nullable();
            $table->string('tracking_category')->nullable();
            $table->string('tracking_option')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('xero_sync_batches', function (Blueprint $table) {
            $table->id();
            $table->date('period_from');
            $table->date('period_to');
            $table->string('kind', 30)->default('daily_summary'); // daily_summary | transactions
            $table->string('status', 20)->default('draft');       // draft | approved | sending | sent | partial | failed
            $table->unsignedInteger('line_count')->default(0);
            $table->decimal('gross', 12, 2)->default(0);
            $table->decimal('refunds', 12, 2)->default(0);
            $table->decimal('fees', 12, 2)->default(0);
            $table->decimal('net', 12, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('xero_sync_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('xero_sync_batches')->cascadeOnDelete();
            $table->string('source_type', 40);   // e.g. donation, guest_donation, ticket_order, daily_summary
            $table->string('source_id', 80);     // record id, or e.g. 2026-11-03:Cash:donations
            $table->string('mapping_key', 60)->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('xero_object_type', 40)->nullable();
            $table->string('xero_object_id')->nullable();
            $table->string('status', 20)->default('pending'); // pending | sent | failed | skipped
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();
            $table->unique(['source_type', 'source_id']);
        });

        // The accounts the treasurer maps (codes are filled in from the connected Xero
        // organisation, never assumed).
        $rows = [
            ['income.general_donations', 'General donations', 'income'],
            ['income.event_donations', 'Event / festival donations', 'income'],
            ['income.restricted_donations', 'Restricted fund donations (e.g. renovation, Kumbabishekam)', 'income'],
            ['income.ehundi', 'e-Hundi', 'income'],
            ['income.religious_services', 'Religious services (archana, pooja)', 'income'],
            ['income.ticket_sales', 'Ticket sales', 'income'],
            ['income.other', 'Other income', 'income'],
            ['clearing.cash', 'Cash clearing', 'clearing'],
            ['clearing.eftpos', 'EFTPOS clearing', 'clearing'],
            ['clearing.online', 'Online payments clearing (Stripe)', 'clearing'],
            ['clearing.bank', 'Bank account (transfers in)', 'clearing'],
            ['other.refunds', 'Refunds', 'other'],
            ['other.fees', 'Payment processing fees', 'other'],
        ];
        foreach ($rows as $i => [$key, $label, $group]) {
            DB::table('xero_account_mappings')->insert([
                'key' => $key, 'label' => $label, 'group' => $group, 'sort_order' => ($i + 1) * 10,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('xero_sync_items');
        Schema::dropIfExists('xero_sync_batches');
        Schema::dropIfExists('xero_account_mappings');
        Schema::dropIfExists('xero_connections');
    }
};
