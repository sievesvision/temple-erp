<?php

namespace Database\Seeders;

use App\Services\CommitteeAccess;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sample data for trying the Organisation modules on the TEST site:
 *   php artisan db:seed --class=OrganisationSampleSeeder --force
 *
 * Adds a past committee term and sample members on the current one, 30 temple members with
 * a mix of paid / part-paid / unpaid subscriptions over three years, three sub-committees
 * with people and tasks, and a custom email group. Every address is @example.com, so no
 * real person is ever emailed. Refuses to run in production. Safe to run twice: it removes
 * its own earlier sample rows first.
 */
class OrganisationSampleSeeder extends Seeder
{
    private const TAG = '[sample]';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('Sample data is for the test site only — not run in production.');
            return;
        }
        $this->clear();
        $now = now();

        // ── Temple members ─────────────────────────────────
        $types = DB::table('member_types')->pluck('id', 'name');
        $fees = DB::table('member_types')->pluck('annual_fee', 'id');
        $first = ['Arun', 'Bhavani', 'Chandran', 'Devi', 'Ganesh', 'Hema', 'Indran', 'Janani', 'Kumar', 'Lakshmi', 'Mohan', 'Nalini', 'Prakash', 'Revathi', 'Selvam',
                  'Tharani', 'Uma', 'Vasanth', 'Yamuna', 'Bala', 'Kavitha', 'Ravi', 'Sathya', 'Thilak', 'Vani', 'Anand', 'Geetha', 'Karthik', 'Meena', 'Suresh'];
        $last = ['Sivakumar', 'Rajendran', 'Pillai', 'Murugan', 'Thevarajah', 'Kandiah', 'Nadarajah', 'Ponnambalam', 'Sinnathamby', 'Arumugam'];
        $suburbs = [['Sunnybank', '4109'], ['Eight Mile Plains', '4113'], ['Carindale', '4152'], ['Indooroopilly', '4068'], ['Springfield', '4300'], ['Calamvale', '4116']];
        $year = now()->month >= 7 ? now()->year : now()->year - 1;
        $memberIds = [];
        foreach ($first as $i => $f) {
            $l = $last[$i % count($last)];
            $type = match (true) { $i < 3 => 'Life', $i % 4 === 0 => 'Concession', $i % 2 === 0 => 'Family', default => 'Individual' };
            [$suburb, $pc] = $suburbs[$i % count($suburbs)];
            $id = DB::table('temple_members')->insertGetId([
                'member_no' => 'S' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'name' => "{$f} {$l}",
                'email' => strtolower($f . '.' . $l) . '@example.com', 'mobile' => '04' . str_pad((string) (11000000 + $i * 7919), 8, '0', STR_PAD_LEFT),
                'address' => (10 + $i) . ' Temple Street', 'suburb' => $suburb, 'postcode' => $pc,
                'member_type_id' => $types[$type], 'household' => $type === 'Family' ? "Spouse and 2 children" : null,
                'joined_on' => now()->subYears(1 + $i % 9)->startOfYear()->toDateString(),
                'status' => $i === 28 ? 'Resigned' : 'Active', 'email_opt_in' => $i % 7 !== 0,
                'notes' => self::TAG, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $memberIds[] = $id;
            if ($type === 'Life' || $i === 28) {
                continue;
            }
            $fee = (float) $fees[$types[$type]];
            foreach ([$year - 2, $year - 1, $year] as $y) {
                $roll = ($i * 37 + $y) % 10;
                [$status, $paid] = $y < $year
                    ? ($roll < 8 ? ['Paid', $fee] : ['Unpaid', 0])
                    : ($roll < 5 ? ['Paid', $fee] : ($roll < 7 ? ['Part paid', round($fee / 2, 2)] : ($roll < 8 ? ['Waived', 0] : ['Unpaid', 0])));
                DB::table('member_subscriptions')->insert([
                    'member_id' => $id, 'year' => $y, 'amount_due' => $fee, 'amount_paid' => $paid, 'status' => $status,
                    'paid_on' => $paid > 0 ? \Carbon\Carbon::create($y, 7 + ($i % 5), 5 + ($i % 20))->toDateString() : null,
                    'payment_method' => $paid > 0 ? ['Cash', 'Bank Transfer', 'EFT Terminal'][$i % 3] : null,
                    'reference' => $paid > 0 ? 'SUB-' . $y . '-' . ($i + 1) : null, 'notes' => self::TAG,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        // ── Committee: a past term, and sample members on the current one ───
        $pos = DB::table('committee_positions')->pluck('id', 'title');
        $current = DB::table('committee_terms')->where('is_current', true)->first();
        $start = \Carbon\Carbon::parse($current->starts_on ?? now()->startOfYear())->subYear();
        $pastId = DB::table('committee_terms')->insertGetId([
            'name' => $start->year . '–' . substr((string) ($start->year + 1), 2), 'starts_on' => $start->toDateString(),
            'ends_on' => $start->copy()->addYear()->subDay()->toDateString(), 'elected_on' => $start->copy()->subWeeks(3)->toDateString(),
            'is_current' => false, 'notes' => self::TAG, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $roster = [['President', 0], ['Vice President', 1], ['Secretary', 2], ['Treasurer', 3], ['Assistant Secretary', 4], ['Committee Member', 5], ['Committee Member', 6]];
        foreach ($roster as $n => [$title, $mi]) {
            $m = DB::table('temple_members')->find($memberIds[$mi]);
            DB::table('committee_term_members')->insert([
                'term_id' => $pastId, 'position_id' => $pos[$title], 'temple_member_id' => $m->id, 'name' => $m->name, 'email' => $m->email, 'mobile' => $m->mobile,
                'bio' => self::TAG, 'granted_roles' => '[]', 'sort_order' => $n, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        if ($current) {
            // Four of last year's committee continue; three new faces.
            foreach ([['President', 1], ['Secretary', 2], ['Treasurer', 3], ['Committee Member', 5], ['Vice President', 7], ['Assistant Treasurer', 8], ['Committee Member', 9]] as $n => [$title, $mi]) {
                $m = DB::table('temple_members')->find($memberIds[$mi]);
                $id = DB::table('committee_term_members')->insertGetId([
                    'term_id' => $current->id, 'position_id' => $pos[$title], 'temple_member_id' => $m->id, 'name' => $m->name, 'email' => $m->email, 'mobile' => $m->mobile,
                    'bio' => self::TAG, 'granted_roles' => '[]', 'sort_order' => 100 + $n, 'created_at' => $now, 'updated_at' => $now,
                ]);
                CommitteeAccess::sync(DB::table('committee_term_members')->find($id));
            }
        }

        // ── Sub-committees ─────────────────────────────────
        $subs = [
            ['Thai Pongal festival', 'Plan and run the Thai Pongal celebration: pongal pots, cultural programme, food stalls and volunteers.', [10, 11, 12, 13], [
                ['Book the hall and marquee', 'Done', -20, 'High'], ['Order 40 pongal pots and firewood', 'In progress', 5, 'High'],
                ['Cultural programme running sheet', 'To do', 12, 'Normal'], ['Volunteer roster', 'To do', -2, 'Normal'], ['Council event permit', 'Done', -30, 'High'],
            ]],
            ['Kitchen & annadhanam', 'Weekly annadhanam, kitchen hygiene and supplies.', [14, 15, 16], [
                ['Food safety certificate renewal', 'To do', 20, 'High'], ['Monthly grocery order', 'In progress', 3, 'Normal'], ['Deep clean roster', 'Done', -7, 'Low'],
            ]],
            ['Building & maintenance', 'Repairs, the car park resurfacing and the new storage shed.', [17, 18, 19], [
                ['Three quotes for car park resurfacing', 'In progress', 14, 'Normal'], ['Fix leaking gopuram gutter', 'To do', -5, 'High'],
            ]],
        ];
        foreach ($subs as [$name, $purpose, $people, $tasks]) {
            $sid = DB::table('subcommittees')->insertGetId(['name' => $name . ' ' . self::TAG, 'purpose' => $purpose, 'status' => 'Active', 'starts_on' => now()->subMonths(2)->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
            DB::table('email_groups')->insert(['name' => $name . ' ' . self::TAG, 'source' => 'subcommittee', 'source_id' => $sid, 'description' => "Members of the {$name} sub-committee.", 'created_at' => $now, 'updated_at' => $now]);
            $pids = [];
            foreach ($people as $k => $mi) {
                $m = DB::table('temple_members')->find($memberIds[$mi]);
                $pids[] = DB::table('subcommittee_members')->insertGetId(['subcommittee_id' => $sid, 'source' => 'member', 'source_id' => $m->id, 'name' => $m->name, 'email' => $m->email, 'mobile' => $m->mobile, 'is_lead' => $k === 0, 'created_at' => $now, 'updated_at' => $now]);
            }
            foreach ($tasks as $k => [$title, $status, $due, $prio]) {
                DB::table('subcommittee_tasks')->insert([
                    'subcommittee_id' => $sid, 'title' => $title, 'assignee_id' => $pids[$k % count($pids)], 'due_on' => now()->addDays($due)->toDateString(),
                    'status' => $status, 'priority' => $prio, 'completed_at' => $status === 'Done' ? $now : null, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        // ── A custom email group ───────────────────────────
        $gid = DB::table('email_groups')->insertGetId(['name' => 'Festival volunteers ' . self::TAG, 'source' => 'custom', 'description' => 'People who help at festivals.', 'created_at' => $now, 'updated_at' => $now]);
        foreach (array_slice($memberIds, 20, 6) as $mid) {
            $m = DB::table('temple_members')->find($mid);
            DB::table('email_group_members')->insert(['email_group_id' => $gid, 'name' => $m->name, 'email' => $m->email, 'created_at' => $now, 'updated_at' => $now]);
        }

        $this->command?->info('Sample organisation data added (30 members, 2 committee terms, 3 sub-committees, 1 custom email group).');
    }

    /** Remove earlier sample rows (all tagged), including the sign-ins they created. */
    private function clear(): void
    {
        foreach (DB::table('committee_term_members')->where('bio', self::TAG)->get() as $m) {
            CommitteeAccess::revoke($m);
        }
        DB::table('committee_term_members')->where('bio', self::TAG)->delete();
        DB::table('committee_terms')->where('notes', self::TAG)->delete();
        // Only the sign-ins made for sample people, and only once nothing else uses them.
        $sampleEmails = DB::table('temple_members')->where('notes', self::TAG)->whereNotNull('email')->pluck('email');
        DB::table('users')->whereIn('email', $sampleEmails)->where('role', 'Devotee')
            ->whereNotExists(fn ($q) => $q->from('devotees')->whereColumn('devotees.user_id', 'users.id'))->delete();
        DB::table('email_groups')->where('name', 'like', '%' . self::TAG)->delete();
        DB::table('subcommittees')->where('name', 'like', '%' . self::TAG)->delete();
        DB::table('temple_members')->where('notes', self::TAG)->delete();
    }
}
