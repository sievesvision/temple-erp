<?php

namespace App\Http\Controllers;

use App\Models\RolePermission;
use App\Services\AuditLogService;
use App\Services\CommitteeAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Organisation › Committee — the committee roster, one per term (e.g. 2026–27).
 *
 *   A new term starts empty (after an election) or as a copy of another (carried forward).
 *   Making a term current hands sign-in access to its members and takes it back from the
 *   outgoing ones (App\Services\CommitteeAccess). Past terms stay as the record of who
 *   served, in which position, with their photo and details.
 */
class CommitteeTermController extends Controller
{
    private function can(string $action): bool
    {
        $role = session('active_role', Auth::user()->role ?? null);
        // Everyone on the committee can see the roster; changing it follows Roles & permissions.
        return $role === 'Admin' || ($action === 'view' && $role === 'Committee') || RolePermission::can($role, 'committee', $action);
    }

    private function guard(string $action): void
    {
        abort_unless(Auth::check() && $this->can($action), 403, 'Unauthorized access.');
    }

    public function index(Request $request)
    {
        $this->guard('view');

        $terms = DB::table('committee_terms')->orderByDesc('starts_on')->get();
        $term = $request->filled('term') ? $terms->firstWhere('id', (int) $request->get('term'))
            : ($terms->firstWhere('is_current', true) ?? $terms->first());
        $positions = DB::table('committee_positions')->orderBy('sort_order')->orderBy('title')->get();

        $members = $term ? DB::table('committee_term_members as m')
            ->leftJoin('committee_positions as p', 'p.id', '=', 'm.position_id')
            ->leftJoin('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.term_id', $term->id)
            ->select('m.*', 'p.title as position', 'p.is_office_bearer', 'p.role_email', 'p.access_role', 'p.sort_order as position_order', 'u.last_login_at')
            ->orderBy('p.sort_order')->orderBy('m.sort_order')->orderBy('m.name')
            ->get() : collect();

        $filled = $members->whereNull('left_on')->pluck('position_id')->filter()->unique();
        $vacant = $positions->where('is_office_bearer', true)->reject(fn ($p) => $filled->contains($p->id))->values();

        // Who has served the longest — every term a person (by email, else name) appears in.
        $service = DB::table('committee_term_members')->join('committee_terms', 'committee_terms.id', '=', 'committee_term_members.term_id')
            ->select('committee_term_members.email', 'committee_term_members.name', 'committee_terms.name as term')
            ->get()->groupBy(fn ($r) => strtolower($r->email ?: $r->name))->map->count();

        $templeMembers = DB::table('temple_members')->where('status', 'Active')->orderBy('name')->select('id', 'name', 'email', 'mobile', 'member_no')->get();

        return view('admin.committee.index', [
            'terms' => $terms, 'term' => $term, 'positions' => $positions, 'members' => $members,
            'vacant' => $vacant, 'service' => $service, 'templeMembers' => $templeMembers,
            'canAdd' => $this->can('add'), 'canEdit' => $this->can('edit'), 'canDelete' => $this->can('delete'),
            'positionRoles' => CommitteeAccess::POSITION_ROLES,
        ]);
    }

    // ── Terms ──────────────────────────────────────────────

    public function storeTerm(Request $request)
    {
        $this->guard('add');
        $data = $request->validate([
            'name' => 'required|string|max:60',
            'starts_on' => 'required|date',
            'ends_on' => 'nullable|date|after:starts_on',
            'elected_on' => 'nullable|date',
            'copy_from' => 'nullable|integer|exists:committee_terms,id',
            'make_current' => 'nullable|boolean',
        ]);

        $termId = DB::table('committee_terms')->insertGetId([
            'name' => $data['name'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'] ?? null,
            'elected_on' => $data['elected_on'] ?? null, 'is_current' => false, 'created_by' => Auth::id(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $copied = !empty($data['copy_from']) ? CommitteeAccess::carryForward((int) $data['copy_from'], $termId) : 0;
        $msg = "Term {$data['name']} created" . ($copied ? " with {$copied} members carried forward." : ' — add the elected members below.');
        if ($request->boolean('make_current')) {
            CommitteeAccess::makeCurrent($termId);
            $msg .= ' It is now the current committee.';
        }
        AuditLogService::log("Committee term {$data['name']} created" . ($copied ? " (carried forward {$copied})" : ''));

        return redirect()->route('admin.committee.index', ['term' => $termId])->with('success', $msg);
    }

    public function updateTerm(Request $request, int $term)
    {
        $this->guard('edit');
        $data = $request->validate([
            'name' => 'required|string|max:60',
            'starts_on' => 'required|date',
            'ends_on' => 'nullable|date|after:starts_on',
            'elected_on' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
        ]);
        DB::table('committee_terms')->where('id', $term)->update($data + ['updated_at' => now()]);

        return redirect()->route('admin.committee.index', ['term' => $term])->with('success', 'Term updated.');
    }

    public function makeCurrent(int $term)
    {
        $this->guard('edit');
        $row = DB::table('committee_terms')->find($term);
        abort_unless($row, 404);
        $notes = CommitteeAccess::makeCurrent($term);
        AuditLogService::log("Committee term {$row->name} made current");

        $links = collect($notes)->filter(fn ($n) => $n['setup_url'])->values();
        return redirect()->route('admin.committee.index', ['term' => $term])
            ->with('success', "{$row->name} is now the current committee. " . count($notes) . ' members have access; the previous committee\'s access was taken back.')
            ->with('setup_links', $links->all());
    }

    public function destroyTerm(int $term)
    {
        $this->guard('delete');
        $row = DB::table('committee_terms')->find($term);
        abort_unless($row, 404);
        if ($row->is_current) {
            return back()->with('error', 'The current committee can\'t be deleted. Make another term current first.');
        }
        foreach (DB::table('committee_term_members')->where('term_id', $term)->get() as $m) {
            CommitteeAccess::revoke($m);
        }
        DB::table('committee_terms')->where('id', $term)->delete();
        AuditLogService::log("Committee term {$row->name} deleted");

        return redirect()->route('admin.committee.index')->with('success', "Term {$row->name} deleted.");
    }

    // ── Members ────────────────────────────────────────────

    private function memberData(Request $request): array
    {
        return $request->validate([
            'position_id' => 'required|integer|exists:committee_positions,id',
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile' => 'nullable|string|max:30',
            'bio' => 'nullable|string|max:2000',
            'joined_on' => 'nullable|date',
            'left_on' => 'nullable|date',
            'temple_member_id' => 'nullable|integer|exists:temple_members,id',
            'photo' => 'nullable|image|max:4096',
        ]);
    }

    private function savePhoto(Request $request): ?string
    {
        if (!$request->hasFile('photo')) {
            return null;
        }
        $file = $request->file('photo');
        $name = 'c' . now()->format('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $file->move(public_path('uploads/committee'), $name);
        return 'uploads/committee/' . $name;
    }

    public function storeMember(Request $request, int $term)
    {
        $this->guard('add');
        abort_unless(DB::table('committee_terms')->where('id', $term)->exists(), 404);
        $data = $this->memberData($request);
        $photo = $this->savePhoto($request);
        unset($data['photo']);

        $id = DB::table('committee_term_members')->insertGetId($data + [
            'term_id' => $term, 'photo' => $photo, 'granted_roles' => json_encode([]),
            'sort_order' => (int) DB::table('committee_term_members')->where('term_id', $term)->max('sort_order') + 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $result = CommitteeAccess::sync(DB::table('committee_term_members')->find($id));
        AuditLogService::log("Committee member {$data['name']} added");

        return redirect()->route('admin.committee.index', ['term' => $term])
            ->with('success', "{$data['name']} added. {$result['note']}")
            ->with('setup_links', $result['setup_url'] ? [['name' => $data['name'], 'setup_url' => $result['setup_url']]] : []);
    }

    public function updateMember(Request $request, int $member)
    {
        $this->guard('edit');
        $row = DB::table('committee_term_members')->find($member);
        abort_unless($row, 404);
        $data = $this->memberData($request);
        unset($data['photo']);
        if ($photo = $this->savePhoto($request)) {
            $data['photo'] = $photo;
        }
        if ($request->boolean('remove_photo')) {
            $data['photo'] = null;
        }
        DB::table('committee_term_members')->where('id', $member)->update($data + ['updated_at' => now()]);

        // Keep the linked sign-in's name / contact in step while this is the current term.
        $fresh = DB::table('committee_term_members')->find($member);
        $isCurrent = (bool) DB::table('committee_terms')->where('id', $fresh->term_id)->value('is_current');
        if ($isCurrent && $fresh->user_id) {
            DB::table('users')->where('id', $fresh->user_id)->update(array_filter(['name' => $fresh->name, 'mobile' => $fresh->mobile ?: null]) + ['updated_at' => now()]);
        }
        $result = CommitteeAccess::sync($fresh);

        return redirect()->route('admin.committee.index', ['term' => $fresh->term_id])
            ->with('success', "{$fresh->name} updated. {$result['note']}")
            ->with('setup_links', $result['setup_url'] ? [['name' => $fresh->name, 'setup_url' => $result['setup_url']]] : []);
    }

    public function destroyMember(int $member)
    {
        $this->guard('delete');
        $row = DB::table('committee_term_members')->find($member);
        abort_unless($row, 404);
        CommitteeAccess::revoke($row);
        DB::table('committee_term_members')->where('id', $member)->delete();
        AuditLogService::log("Committee member {$row->name} removed from the roster");

        return redirect()->route('admin.committee.index', ['term' => $row->term_id])->with('success', "{$row->name} removed from this term.");
    }

    // ── Positions ──────────────────────────────────────────

    public function savePosition(Request $request, ?int $position = null)
    {
        $this->guard($position ? 'edit' : 'add');
        $data = $request->validate([
            'title' => 'required|string|max:100',
            'access_role' => 'required|in:' . implode(',', array_keys(CommitteeAccess::POSITION_ROLES)),
            'role_email' => 'nullable|email|max:255',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_office_bearer' => 'nullable|boolean',
        ]);
        $data['is_office_bearer'] = $request->boolean('is_office_bearer');
        $data['sort_order'] = $data['sort_order'] ?? ((int) DB::table('committee_positions')->max('sort_order') + 10);
        if ($position) {
            DB::table('committee_positions')->where('id', $position)->update($data + ['updated_at' => now()]);
            // Access follows the position's role for the current term.
            foreach (DB::table('committee_term_members as m')->join('committee_terms as t', 't.id', '=', 'm.term_id')
                ->where('t.is_current', true)->where('m.position_id', $position)->select('m.*')->get() as $m) {
                CommitteeAccess::sync($m);
            }
        } else {
            DB::table('committee_positions')->insert($data + ['created_at' => now(), 'updated_at' => now()]);
        }

        return back()->with('success', 'Position saved.');
    }

    public function destroyPosition(int $position)
    {
        $this->guard('delete');
        if (DB::table('committee_term_members')->where('position_id', $position)->exists()) {
            return back()->with('error', 'That position has members in a term, so it can\'t be deleted. Rename it instead.');
        }
        DB::table('committee_positions')->where('id', $position)->delete();

        return back()->with('success', 'Position deleted.');
    }
}
