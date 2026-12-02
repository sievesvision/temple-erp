<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Organisation modules (v3.8):
 *
 *   Committee         committee_positions · committee_terms · committee_term_members
 *                     One roster per term (e.g. 2026–27). A new term starts empty (an
 *                     election) or as a copy of another (carried forward). Members of the
 *                     CURRENT term get a sign-in with the Committee role, plus their
 *                     position's own role (e.g. Treasurer → Accountant). The old flat
 *                     `committees` table stays as the role grant itself.
 *
 *   Temple members    member_types · temple_members · member_subscriptions
 *                     The membership register and yearly subscriptions. Members do not
 *                     sign in; a member may be linked to a devotee account.
 *
 *   Sub-committees    subcommittees · subcommittee_members · subcommittee_tasks
 *                     Working groups with a lead, members (drawn from devotees, temple
 *                     members or anyone) and a task list.
 *
 *   Email groups      email_groups · email_group_members · email_messages
 *                     Built-in groups (committee, sub-committees, members, devotees) and
 *                     custom ones. A group with its own address (a Google Workspace group)
 *                     is emailed once at that address; otherwise each person gets their
 *                     own copy, so no one sees anyone else's address.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── Committee ─────────────────────────────────────────
        Schema::create('committee_positions', function (Blueprint $table) {
            $table->id();
            $table->string('title', 100);
            $table->string('access_role', 40)->default('Committee'); // extra role besides Committee: Accountant, Event Coordinator… or Committee only
            $table->string('role_email')->nullable();                 // e.g. president@temple.org.au — shared by whoever holds it
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_office_bearer')->default(false);
            $table->timestamps();
        });

        Schema::create('committee_terms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);                 // "2026–27"
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->boolean('is_current')->default(false);
            $table->date('elected_on')->nullable();     // date of the AGM / election
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('committee_term_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained('committee_terms')->cascadeOnDelete();
            $table->foreignId('position_id')->nullable()->constrained('committee_positions')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('temple_member_id')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('mobile', 30)->nullable();
            $table->string('photo')->nullable();        // storage path (public disk)
            $table->text('bio')->nullable();
            $table->date('joined_on')->nullable();
            $table->date('left_on')->nullable();        // resigned mid-term
            $table->json('granted_roles')->nullable();  // roles this roster gave them, so ending the term takes back only those
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['term_id', 'position_id']);
        });

        // ── Temple members & subscriptions ────────────────────
        Schema::create('member_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->decimal('annual_fee', 10, 2)->default(0);
            $table->boolean('is_life')->default(false);  // life members pay once, never yearly
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('temple_members', function (Blueprint $table) {
            $table->id();
            $table->string('member_no', 20)->unique();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('mobile', 30)->nullable();
            $table->string('address')->nullable();
            $table->string('suburb', 80)->nullable();
            $table->string('postcode', 10)->nullable();
            $table->foreignId('member_type_id')->nullable()->constrained('member_types')->nullOnDelete();
            $table->text('household')->nullable();     // family members covered
            $table->date('joined_on')->nullable();
            $table->string('status', 20)->default('Active'); // Active · Resigned · Deceased
            $table->unsignedBigInteger('devotee_id')->nullable();
            $table->boolean('email_opt_in')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('member_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('temple_members')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');      // membership year starting 1 July (2026 = 2026–27)
            $table->decimal('amount_due', 10, 2)->default(0);
            $table->decimal('amount_paid', 10, 2)->default(0);
            $table->date('paid_on')->nullable();
            $table->string('payment_method', 30)->nullable();
            $table->string('reference', 80)->nullable();
            $table->string('status', 20)->default('Unpaid'); // Unpaid · Part paid · Paid · Waived
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['member_id', 'year']);
        });

        // ── Sub-committees ────────────────────────────────────
        Schema::create('subcommittees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('purpose')->nullable();
            $table->string('status', 20)->default('Active'); // Active · Closed
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('group_email')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('subcommittee_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subcommittee_id')->constrained('subcommittees')->cascadeOnDelete();
            $table->string('source', 20)->default('other');  // devotee · member · committee · other
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('mobile', 30)->nullable();
            $table->boolean('is_lead')->default(false);
            $table->string('role_note', 80)->nullable();
            $table->timestamps();
        });

        Schema::create('subcommittee_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subcommittee_id')->constrained('subcommittees')->cascadeOnDelete();
            $table->string('title');
            $table->text('details')->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('subcommittee_members')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->string('status', 20)->default('To do'); // To do · In progress · Done
            $table->string('priority', 10)->default('Normal'); // Low · Normal · High
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // ── Email groups ──────────────────────────────────────
        Schema::create('email_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('source', 30)->default('custom'); // committee · subcommittee · members · devotees · custom
            $table->unsignedBigInteger('source_id')->nullable(); // subcommittee id
            $table->string('group_email')->nullable();       // Google Workspace group address, once set up
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('email_group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_group_id')->constrained('email_groups')->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->string('email');
            $table->timestamps();
            $table->unique(['email_group_id', 'email']);
        });

        Schema::create('email_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_group_id')->nullable()->constrained('email_groups')->nullOnDelete();
            $table->string('group_name');
            $table->string('subject');
            $table->longText('body');
            $table->string('delivery', 20);            // group_address · individual
            $table->unsignedInteger('recipients')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();

        // Positions — a typical temple management committee. Editable on the Committee page.
        $positions = [
            ['President', 'Committee', true], ['Vice President', 'Committee', true], ['Secretary', 'Committee', true],
            ['Assistant Secretary', 'Committee', false], ['Treasurer', 'Accountant', true], ['Assistant Treasurer', 'Accountant', false],
            ['Committee Member', 'Committee', false],
        ];
        foreach ($positions as $i => [$title, $role, $officer]) {
            DB::table('committee_positions')->insert(['title' => $title, 'access_role' => $role, 'is_office_bearer' => $officer, 'sort_order' => ($i + 1) * 10, 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach ([['Individual', 50, false], ['Family', 100, false], ['Concession', 25, false], ['Life', 1001, true]] as $i => [$name, $fee, $life]) {
            DB::table('member_types')->insert(['name' => $name, 'annual_fee' => $fee, 'is_life' => $life, 'sort_order' => ($i + 1) * 10, 'created_at' => $now, 'updated_at' => $now]);
        }

        // Carry today's committee (the flat `committees` grants) into a first, current term,
        // so nobody loses access and the roster starts from what is there.
        $start = $now->month >= 7 ? $now->year : $now->year - 1;
        $termId = DB::table('committee_terms')->insertGetId([
            'name' => $start . '–' . substr((string) ($start + 1), 2), 'starts_on' => $start . '-07-01', 'ends_on' => ($start + 1) . '-06-30',
            'is_current' => true, 'notes' => 'Created from the committee list in place before yearly terms.', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $positionIds = DB::table('committee_positions')->pluck('id', 'title');
        $rows = DB::table('committees')->join('users', 'users.id', '=', 'committees.user_id')
            ->select('users.id', 'users.name', 'users.email', 'users.mobile', 'committees.position')->get();
        foreach ($rows as $i => $r) {
            $pid = $positionIds[$r->position] ?? null;
            if (!$pid && $r->position) {
                $pid = DB::table('committee_positions')->insertGetId(['title' => $r->position, 'access_role' => 'Committee', 'sort_order' => 500 + $i, 'created_at' => $now, 'updated_at' => $now]);
                $positionIds[$r->position] = $pid;
            }
            DB::table('committee_term_members')->insert([
                'term_id' => $termId, 'position_id' => $pid ?: $positionIds['Committee Member'], 'user_id' => $r->id,
                'name' => $r->name, 'email' => $r->email, 'mobile' => $r->mobile,
                'granted_roles' => json_encode(['Committee']), 'sort_order' => $i, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // Built-in email groups.
        foreach ([['Committee', 'committee', 'Everyone on the current committee.'], ['Temple members', 'members', 'Active temple members who accept emails.'], ['All devotees', 'devotees', 'Every registered devotee with an email address.']] as [$name, $source, $desc]) {
            DB::table('email_groups')->insert(['name' => $name, 'source' => $source, 'description' => $desc, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        foreach (['email_messages', 'email_group_members', 'email_groups', 'subcommittee_tasks', 'subcommittee_members', 'subcommittees',
                  'member_subscriptions', 'temple_members', 'member_types', 'committee_term_members', 'committee_terms', 'committee_positions'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
