<?php

namespace App\Http\Controllers;

use App\Services\AuditLogService;
use App\Services\PaymentMethods;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Organisation › Temple members — the membership register and yearly subscriptions.
 *
 * The membership year runs 1 July – 30 June (the financial year), stored as its starting
 * year: 2026 = "2026–27". "Raise subscriptions" creates the year's Unpaid row for every
 * active member (life members excepted); recording a payment fills it in. Members do not
 * sign in — this is a register kept by the committee.
 */
class TempleMemberController extends Controller
{
    public const STATUSES = ['Active', 'Resigned', 'Deceased'];

    public static function currentYear(): int
    {
        return now()->month >= 7 ? now()->year : now()->year - 1;
    }

    public static function yearLabel(int $year): string
    {
        return $year . '–' . substr((string) ($year + 1), 2);
    }

    public function index(Request $request)
    {
        $year = (int) $request->get('year', self::currentYear());
        $types = DB::table('member_types')->orderBy('sort_order')->get();

        $members = DB::table('temple_members as m')
            ->leftJoin('member_types as t', 't.id', '=', 'm.member_type_id')
            ->leftJoin('member_subscriptions as s', fn ($j) => $j->on('s.member_id', '=', 'm.id')->where('s.year', $year))
            ->select('m.*', 't.name as type_name', 't.is_life', 't.annual_fee',
                's.id as sub_id', 's.amount_due', 's.amount_paid', 's.status as sub_status', 's.paid_on', 's.payment_method', 's.reference')
            ->orderBy('m.name')->get();

        $active = $members->where('status', 'Active');
        $billable = $active->where('is_life', '!=', 1);
        $paid = $billable->whereIn('sub_status', ['Paid', 'Waived']);
        $collected = (float) DB::table('member_subscriptions')->where('year', $year)->sum('amount_paid');
        $outstanding = (float) $billable->sum(fn ($m) => $m->sub_id
            ? (in_array($m->sub_status, ['Paid', 'Waived'], true) ? 0 : max(0, $m->amount_due - $m->amount_paid))
            : (float) $m->annual_fee);
        $notRaised = $billable->whereNull('sub_id')->count();

        // Five-year view of collections for the trend.
        $years = range($year - 4, $year);
        $history = collect($years)->map(fn ($y) => [
            'label' => self::yearLabel($y),
            'paid' => (float) DB::table('member_subscriptions')->where('year', $y)->sum('amount_paid'),
            'members' => DB::table('member_subscriptions')->where('year', $y)->whereIn('status', ['Paid', 'Waived'])->count(),
        ]);
        $yearsWithData = DB::table('member_subscriptions')->distinct()->pluck('year')->push(self::currentYear())->push($year)->unique()->sortDesc()->values();

        return view('admin.members.index', [
            'year' => $year, 'yearLabel' => self::yearLabel($year), 'years' => $yearsWithData,
            'types' => $types, 'members' => $members, 'active' => $active, 'billable' => $billable, 'paid' => $paid,
            'collected' => $collected, 'outstanding' => $outstanding, 'notRaised' => $notRaised, 'history' => $history,
            'methods' => PaymentMethods::offline(),
            'devotees' => DB::table('devotees')->join('users', 'users.id', '=', 'devotees.user_id')->orderBy('users.name')
                ->select('devotees.devotee_id', 'users.name', 'users.email')->limit(2000)->get(),
        ]);
    }

    private function data(Request $request): array
    {
        $data = $request->validate([
            'member_no' => 'nullable|string|max:20',
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:255',
            'suburb' => 'nullable|string|max:80',
            'postcode' => 'nullable|string|max:10',
            'member_type_id' => 'required|integer|exists:member_types,id',
            'household' => 'nullable|string|max:1000',
            'joined_on' => 'nullable|date',
            'status' => 'required|in:' . implode(',', self::STATUSES),
            'devotee_id' => 'nullable|integer|exists:devotees,devotee_id',
            'notes' => 'nullable|string|max:2000',
        ]);
        $data['email_opt_in'] = $request->boolean('email_opt_in');
        return $data;
    }

    private function nextNumber(): string
    {
        $max = DB::table('temple_members')->where('member_no', 'like', 'M%')->pluck('member_no')
            ->map(fn ($n) => (int) preg_replace('/\D/', '', $n))->max() ?? 0;
        return 'M' . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    public function store(Request $request)
    {
        $data = $this->data($request);
        $data['member_no'] = ($data['member_no'] ?? null) ?: $this->nextNumber();
        if (DB::table('temple_members')->where('member_no', $data['member_no'])->exists()) {
            return back()->withInput()->with('error', "Member number {$data['member_no']} is already used.");
        }
        DB::table('temple_members')->insert($data + ['created_at' => now(), 'updated_at' => now()]);
        AuditLogService::log("Temple member {$data['name']} ({$data['member_no']}) added");

        return back()->with('success', "{$data['name']} added as member {$data['member_no']}.");
    }

    public function update(Request $request, int $member)
    {
        $data = $this->data($request);
        $data['member_no'] = ($data['member_no'] ?? null) ?: DB::table('temple_members')->where('id', $member)->value('member_no');
        if (DB::table('temple_members')->where('member_no', $data['member_no'])->where('id', '!=', $member)->exists()) {
            return back()->withInput()->with('error', "Member number {$data['member_no']} is already used.");
        }
        DB::table('temple_members')->where('id', $member)->update($data + ['updated_at' => now()]);

        return back()->with('success', "{$data['name']} updated.");
    }

    public function destroy(int $member)
    {
        $row = DB::table('temple_members')->find($member);
        abort_unless($row, 404);
        DB::table('temple_members')->where('id', $member)->delete();
        AuditLogService::log("Temple member {$row->name} ({$row->member_no}) deleted");

        return back()->with('success', "{$row->name} deleted, with their subscription history.");
    }

    /** Record a payment (or a waiver) against a member's subscription for a year. */
    public function recordPayment(Request $request, int $member)
    {
        $row = DB::table('temple_members as m')->leftJoin('member_types as t', 't.id', '=', 'm.member_type_id')
            ->where('m.id', $member)->select('m.*', 't.annual_fee')->first();
        abort_unless($row, 404);
        $data = $request->validate([
            'year' => 'required|integer|min:2000|max:2100',
            'amount' => 'nullable|numeric|min:0|max:100000',
            'paid_on' => 'nullable|date',
            'payment_method' => 'nullable|' . PaymentMethods::rule(PaymentMethods::OFFLINE),
            'reference' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:500',
            'waive' => 'nullable|boolean',
        ]);

        $sub = DB::table('member_subscriptions')->where('member_id', $member)->where('year', $data['year'])->first();
        $due = $sub->amount_due ?? (float) $row->annual_fee;
        $paidTotal = ($sub->amount_paid ?? 0) + (float) ($data['amount'] ?? 0);
        $status = $request->boolean('waive') ? 'Waived' : ($paidTotal >= $due && $due > 0 ? 'Paid' : ($paidTotal > 0 ? 'Part paid' : 'Unpaid'));
        if ($due <= 0 && $paidTotal > 0) {
            $status = 'Paid';
        }

        $values = [
            'amount_due' => $due, 'amount_paid' => $paidTotal, 'status' => $status,
            'paid_on' => ($data['amount'] ?? 0) > 0 ? ($data['paid_on'] ?? now()->toDateString()) : ($sub->paid_on ?? null),
            'payment_method' => $data['payment_method'] ?? ($sub->payment_method ?? null),
            'reference' => $data['reference'] ?? ($sub->reference ?? null),
            'notes' => $data['notes'] ?? ($sub->notes ?? null),
            'recorded_by' => Auth::id(), 'updated_at' => now(),
        ];
        DB::table('member_subscriptions')->updateOrInsert(['member_id' => $member, 'year' => $data['year']], $values + ['created_at' => $sub->created_at ?? now()]);
        AuditLogService::log("Subscription {$data['year']} for {$row->name}: {$status}" . (($data['amount'] ?? 0) > 0 ? ' (' . $data['amount'] . ' received)' : ''));

        return back()->with('success', "{$row->name}'s " . self::yearLabel((int) $data['year']) . " subscription is now {$status}.");
    }

    /** Create this year's Unpaid subscription for every active member who doesn't have one. */
    public function raiseYear(Request $request)
    {
        $year = (int) $request->validate(['year' => 'required|integer|min:2000|max:2100'])['year'];
        $members = DB::table('temple_members as m')->join('member_types as t', 't.id', '=', 'm.member_type_id')
            ->where('m.status', 'Active')->where('t.is_life', false)
            ->whereNotExists(fn ($q) => $q->from('member_subscriptions as s')->whereColumn('s.member_id', 'm.id')->where('s.year', $year))
            ->select('m.id', 't.annual_fee')->get();
        foreach ($members as $m) {
            DB::table('member_subscriptions')->insert([
                'member_id' => $m->id, 'year' => $year, 'amount_due' => $m->annual_fee, 'amount_paid' => 0,
                'status' => 'Unpaid', 'recorded_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        AuditLogService::log('Raised ' . $members->count() . ' subscriptions for ' . self::yearLabel($year));

        return back()->with('success', $members->count() . ' subscriptions raised for ' . self::yearLabel($year) . '.');
    }

    public function saveType(Request $request, ?int $type = null)
    {
        $data = $request->validate([
            'name' => 'required|string|max:60',
            'annual_fee' => 'required|numeric|min:0|max:100000',
            'sort_order' => 'nullable|integer|min:0|max:9999',
        ]);
        $data['is_life'] = $request->boolean('is_life');
        $data['sort_order'] = $data['sort_order'] ?? ((int) DB::table('member_types')->max('sort_order') + 10);
        $type
            ? DB::table('member_types')->where('id', $type)->update($data + ['updated_at' => now()])
            : DB::table('member_types')->insert($data + ['created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'Membership type saved.');
    }

    /** The register with this year's subscription, as CSV (opens in Excel). */
    public function export(Request $request)
    {
        $year = (int) $request->get('year', self::currentYear());
        $rows = DB::table('temple_members as m')
            ->leftJoin('member_types as t', 't.id', '=', 'm.member_type_id')
            ->leftJoin('member_subscriptions as s', fn ($j) => $j->on('s.member_id', '=', 'm.id')->where('s.year', $year))
            ->select('m.member_no', 'm.name', 'm.email', 'm.mobile', 'm.address', 'm.suburb', 'm.postcode', 't.name as type', 'm.status', 'm.joined_on',
                's.amount_due', 's.amount_paid', 's.status as subscription', 's.paid_on', 's.payment_method', 's.reference')
            ->orderBy('m.member_no')->get();

        $label = self::yearLabel($year);
        return response()->streamDownload(function () use ($rows, $label) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Member no', 'Name', 'Email', 'Mobile', 'Address', 'Suburb', 'Postcode', 'Type', 'Status', 'Joined', "Due {$label}", "Paid {$label}", 'Subscription', 'Paid on', 'Method', 'Reference']);
            foreach ($rows as $r) {
                fputcsv($out, array_values((array) $r));
            }
            fclose($out);
        }, 'temple-members-' . $year . '.csv', ['Content-Type' => 'text/csv']);
    }
}
