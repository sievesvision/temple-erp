<?php

namespace App\Http\Controllers;

use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Organisation › Sub-committees — working groups the committee sets up (festival,
 * kitchen, building…). Each has a lead, members picked from the committee, temple
 * members or devotees (or anyone, by name and email), and a task list (To do · In
 * progress · Done) with an owner and a due date.
 */
class SubcommitteeController extends Controller
{
    public const TASK_STATUSES = ['To do', 'In progress', 'Done'];
    public const PRIORITIES = ['Low', 'Normal', 'High'];

    public function index(Request $request)
    {
        $status = $request->get('status', 'Active');
        $subs = DB::table('subcommittees')->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderBy('name')->get();
        $ids = $subs->pluck('id');
        $people = DB::table('subcommittee_members')->whereIn('subcommittee_id', $ids)->get()->groupBy('subcommittee_id');
        $tasks = DB::table('subcommittee_tasks')->whereIn('subcommittee_id', $ids)->get()->groupBy('subcommittee_id');

        $subs->each(function ($s) use ($people, $tasks) {
            $p = $people[$s->id] ?? collect();
            $t = $tasks[$s->id] ?? collect();
            $s->lead = $p->firstWhere('is_lead', true);
            $s->people = $p->count();
            $s->open = $t->where('status', '!=', 'Done')->count();
            $s->done = $t->where('status', 'Done')->count();
            $s->overdue = $t->where('status', '!=', 'Done')->filter(fn ($x) => $x->due_on && $x->due_on < now()->toDateString())->count();
        });

        $counts = DB::table('subcommittees')->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $openTasks = DB::table('subcommittee_tasks as t')->join('subcommittees as s', 's.id', '=', 't.subcommittee_id')
            ->where('s.status', 'Active')->where('t.status', '!=', 'Done');

        return view('admin.subcommittees.index', [
            'subs' => $subs, 'status' => $status, 'counts' => $counts,
            'openTasks' => (clone $openTasks)->count(),
            'overdueTasks' => (clone $openTasks)->whereNotNull('t.due_on')->where('t.due_on', '<', now()->toDateString())->count(),
            'dueSoon' => (clone $openTasks)->leftJoin('subcommittee_members as m', 'm.id', '=', 't.assignee_id')
                ->whereNotNull('t.due_on')->where('t.due_on', '<=', now()->addDays(14)->toDateString())
                ->orderBy('t.due_on')->limit(8)->select('t.*', 's.name as sub_name', 'm.name as assignee')->get(),
        ]);
    }

    private function subData(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'purpose' => 'nullable|string|max:2000',
            'status' => 'nullable|in:Active,Closed',
            'starts_on' => 'nullable|date',
            'ends_on' => 'nullable|date',
            'group_email' => 'nullable|email|max:255',
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->subData($request) + ['status' => 'Active'];
        $data['status'] = $data['status'] ?: 'Active';
        $id = DB::table('subcommittees')->insertGetId($data + ['created_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]);
        // Every sub-committee has its own email group.
        DB::table('email_groups')->insert(['name' => $data['name'], 'source' => 'subcommittee', 'source_id' => $id, 'group_email' => $data['group_email'] ?? null,
            'description' => 'Members of the ' . $data['name'] . ' sub-committee.', 'created_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]);
        AuditLogService::log("Sub-committee {$data['name']} created");

        return redirect()->route('admin.subcommittees.show', $id)->with('success', "{$data['name']} created. Add its lead and members next.");
    }

    public function show(int $sub)
    {
        $row = DB::table('subcommittees')->find($sub);
        abort_unless($row, 404);
        $people = DB::table('subcommittee_members')->where('subcommittee_id', $sub)->orderByDesc('is_lead')->orderBy('name')->get();
        $tasks = DB::table('subcommittee_tasks as t')->leftJoin('subcommittee_members as m', 'm.id', '=', 't.assignee_id')
            ->where('t.subcommittee_id', $sub)->select('t.*', 'm.name as assignee')
            ->orderByRaw("CASE t.priority WHEN 'High' THEN 0 WHEN 'Normal' THEN 1 ELSE 2 END")->orderByRaw('t.due_on IS NULL')->orderBy('t.due_on')->get();

        // People who can be added: the current committee, temple members, devotees.
        $committee = DB::table('committee_term_members as m')->join('committee_terms as t', 't.id', '=', 'm.term_id')
            ->leftJoin('committee_positions as p', 'p.id', '=', 'm.position_id')
            ->where('t.is_current', true)->whereNull('m.left_on')
            ->select('m.id', 'm.name', 'm.email', 'm.mobile', 'p.title as note')->orderBy('m.name')->get();
        $members = DB::table('temple_members')->where('status', 'Active')->orderBy('name')->select('id', 'name', 'email', 'mobile', 'member_no as note')->get();
        $devotees = DB::table('devotees')->join('users', 'users.id', '=', 'devotees.user_id')->orderBy('users.name')
            ->select('devotees.devotee_id as id', 'users.name', 'users.email', 'users.mobile')->limit(3000)->get();

        return view('admin.subcommittees.show', [
            'sub' => $row, 'people' => $people, 'tasks' => $tasks,
            'sources' => ['committee' => $committee, 'member' => $members, 'devotee' => $devotees],
            'group' => DB::table('email_groups')->where('source', 'subcommittee')->where('source_id', $sub)->first(),
        ]);
    }

    public function update(Request $request, int $sub)
    {
        $data = $this->subData($request);
        $data['status'] = $data['status'] ?? 'Active';
        DB::table('subcommittees')->where('id', $sub)->update($data + ['updated_at' => now()]);
        DB::table('email_groups')->where('source', 'subcommittee')->where('source_id', $sub)
            ->update(['name' => $data['name'], 'group_email' => $data['group_email'] ?? null, 'is_active' => $data['status'] === 'Active', 'updated_at' => now()]);

        return back()->with('success', 'Sub-committee updated.');
    }

    public function destroy(int $sub)
    {
        $row = DB::table('subcommittees')->find($sub);
        abort_unless($row, 404);
        DB::table('email_groups')->where('source', 'subcommittee')->where('source_id', $sub)->delete();
        DB::table('subcommittees')->where('id', $sub)->delete();
        AuditLogService::log("Sub-committee {$row->name} deleted");

        return redirect()->route('admin.subcommittees.index')->with('success', "{$row->name} deleted.");
    }

    // ── People ─────────────────────────────────────────────

    public function addPerson(Request $request, int $sub)
    {
        abort_unless(DB::table('subcommittees')->where('id', $sub)->exists(), 404);
        $data = $request->validate([
            'source' => 'required|in:committee,member,devotee,other',
            'source_id' => 'nullable|integer',
            'name' => 'required_if:source,other|nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile' => 'nullable|string|max:30',
            'is_lead' => 'nullable|boolean',
            'role_note' => 'nullable|string|max:80',
        ]);

        // Copy the person's details from where they were picked.
        if ($data['source'] !== 'other') {
            $src = match ($data['source']) {
                'committee' => DB::table('committee_term_members')->where('id', $data['source_id'])->select('name', 'email', 'mobile')->first(),
                'member' => DB::table('temple_members')->where('id', $data['source_id'])->select('name', 'email', 'mobile')->first(),
                'devotee' => DB::table('devotees')->join('users', 'users.id', '=', 'devotees.user_id')->where('devotees.devotee_id', $data['source_id'])->select('users.name', 'users.email', 'users.mobile')->first(),
            };
            if (!$src) {
                return back()->with('error', 'Choose who to add.');
            }
            $data['name'] = $src->name;
            $data['email'] = $src->email;
            $data['mobile'] = $src->mobile;
            if (DB::table('subcommittee_members')->where('subcommittee_id', $sub)->where('source', $data['source'])->where('source_id', $data['source_id'])->exists()) {
                return back()->with('error', "{$src->name} is already in this sub-committee.");
            }
        }
        if ($request->boolean('is_lead')) {
            DB::table('subcommittee_members')->where('subcommittee_id', $sub)->update(['is_lead' => false]);
        }
        DB::table('subcommittee_members')->insert([
            'subcommittee_id' => $sub, 'source' => $data['source'], 'source_id' => $data['source'] === 'other' ? null : $data['source_id'],
            'name' => $data['name'], 'email' => $data['email'] ?? null, 'mobile' => $data['mobile'] ?? null,
            'is_lead' => $request->boolean('is_lead'), 'role_note' => $data['role_note'] ?? null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('success', "{$data['name']} added" . ($request->boolean('is_lead') ? ' as the lead.' : '.'));
    }

    public function updatePerson(Request $request, int $sub, int $person)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'email' => 'nullable|email|max:255', 'mobile' => 'nullable|string|max:30',
            'role_note' => 'nullable|string|max:80', 'is_lead' => 'nullable|boolean',
        ]);
        $data['is_lead'] = $request->boolean('is_lead');
        if ($data['is_lead']) {
            DB::table('subcommittee_members')->where('subcommittee_id', $sub)->update(['is_lead' => false]);
        }
        DB::table('subcommittee_members')->where('subcommittee_id', $sub)->where('id', $person)->update($data + ['updated_at' => now()]);

        return back()->with('success', "{$data['name']} updated.");
    }

    public function removePerson(int $sub, int $person)
    {
        DB::table('subcommittee_members')->where('subcommittee_id', $sub)->where('id', $person)->delete();

        return back()->with('success', 'Removed from the sub-committee. Their tasks are now unassigned.');
    }

    // ── Tasks ──────────────────────────────────────────────

    public function saveTask(Request $request, int $sub, ?int $task = null)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'details' => 'nullable|string|max:4000',
            'assignee_id' => 'nullable|integer|exists:subcommittee_members,id',
            'due_on' => 'nullable|date',
            'status' => 'nullable|in:' . implode(',', self::TASK_STATUSES),
            'priority' => 'nullable|in:' . implode(',', self::PRIORITIES),
        ]);
        $data['status'] = $data['status'] ?? 'To do';
        $data['priority'] = $data['priority'] ?? 'Normal';
        $data['completed_at'] = $data['status'] === 'Done' ? now() : null;
        if ($task) {
            DB::table('subcommittee_tasks')->where('subcommittee_id', $sub)->where('id', $task)->update($data + ['updated_at' => now()]);
        } else {
            DB::table('subcommittee_tasks')->insert($data + ['subcommittee_id' => $sub, 'created_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]);
        }

        return back()->with('success', 'Task saved.');
    }

    public function taskStatus(Request $request, int $sub, int $task)
    {
        $status = $request->validate(['status' => 'required|in:' . implode(',', self::TASK_STATUSES)])['status'];
        DB::table('subcommittee_tasks')->where('subcommittee_id', $sub)->where('id', $task)
            ->update(['status' => $status, 'completed_at' => $status === 'Done' ? now() : null, 'updated_at' => now()]);

        return back();
    }

    public function destroyTask(int $sub, int $task)
    {
        DB::table('subcommittee_tasks')->where('subcommittee_id', $sub)->where('id', $task)->delete();

        return back()->with('success', 'Task deleted.');
    }
}
