<?php

namespace App\Http\Controllers;

use App\Services\AuditLogService;
use App\Services\EmailGroups;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Communication › Email groups — the built-in groups (committee, temple members,
 * devotees, each sub-committee) and custom ones, and sending a message to a group.
 * See App\Services\EmailGroups for who is in a group and how sending keeps addresses
 * private.
 */
class EmailGroupController extends Controller
{
    public function index(Request $request)
    {
        $groups = DB::table('email_groups')->orderByRaw("CASE source WHEN 'committee' THEN 0 WHEN 'subcommittee' THEN 1 WHEN 'members' THEN 2 WHEN 'devotees' THEN 3 ELSE 4 END")
            ->orderBy('name')->get();
        $groups->each(function ($g) {
            $g->people = EmailGroups::recipients($g);
        });
        $messages = DB::table('email_messages as e')->leftJoin('users as u', 'u.id', '=', 'e.sent_by')
            ->select('e.*', 'u.name as sender')->orderByDesc('e.created_at')->limit(50)->get();

        return view('admin.email-groups.index', [
            'groups' => $groups, 'messages' => $messages, 'sources' => EmailGroups::SOURCES,
            'compose' => (int) $request->get('compose') ?: null, 'sendingAllowed' => EmailGroups::sendingAllowed(),
        ]);
    }

    /** "Name <email>" or a bare email per line (commas and semicolons also separate). */
    private function parseList(?string $text): array
    {
        $out = [];
        foreach (preg_split('/[\r\n,;]+/', (string) $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(.*)<([^>]+)>$/', $line, $m)) {
                [$name, $email] = [trim($m[1], " \"'"), trim($m[2])];
            } else {
                [$name, $email] = [null, $line];
            }
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out[strtolower($email)] = ['name' => $name ?: null, 'email' => $email];
            }
        }
        return array_values($out);
    }

    private function syncMembers(int $groupId, ?string $text): int
    {
        DB::table('email_group_members')->where('email_group_id', $groupId)->delete();
        $list = $this->parseList($text);
        foreach ($list as $p) {
            DB::table('email_group_members')->insert($p + ['email_group_id' => $groupId, 'created_at' => now(), 'updated_at' => now()]);
        }
        return count($list);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'group_email' => 'nullable|email|max:255',
            'people' => 'nullable|string|max:50000',
        ]);
        $id = DB::table('email_groups')->insertGetId([
            'name' => $data['name'], 'description' => $data['description'] ?? null, 'group_email' => $data['group_email'] ?? null,
            'source' => 'custom', 'created_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $n = $this->syncMembers($id, $data['people'] ?? '');
        AuditLogService::log("Email group {$data['name']} created ({$n} addresses)");

        return back()->with('success', "{$data['name']} created with {$n} " . ($n === 1 ? 'address.' : 'addresses.'));
    }

    public function update(Request $request, int $group)
    {
        $row = DB::table('email_groups')->find($group);
        abort_unless($row, 404);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'group_email' => 'nullable|email|max:255',
            'people' => 'nullable|string|max:50000',
        ]);
        DB::table('email_groups')->where('id', $group)->update([
            'name' => $row->source === 'custom' ? $data['name'] : $row->name,
            'description' => $data['description'] ?? null, 'group_email' => $data['group_email'] ?? null, 'updated_at' => now(),
        ]);
        if ($row->source === 'subcommittee') {
            DB::table('subcommittees')->where('id', $row->source_id)->update(['group_email' => $data['group_email'] ?? null]);
        }
        if ($row->source === 'custom') {
            $this->syncMembers($group, $data['people'] ?? '');
        }

        return back()->with('success', 'Group saved.');
    }

    public function destroy(int $group)
    {
        $row = DB::table('email_groups')->find($group);
        abort_unless($row && $row->source === 'custom', 403, 'Built-in groups can\'t be deleted.');
        DB::table('email_groups')->where('id', $group)->delete();

        return back()->with('success', "{$row->name} deleted.");
    }

    public function send(Request $request, int $group)
    {
        $row = DB::table('email_groups')->find($group);
        abort_unless($row, 404);
        $data = $request->validate(['subject' => 'required|string|max:200', 'body' => 'required|string|max:20000']);

        $r = EmailGroups::send($row, $data['subject'], $data['body'], Auth::id());
        AuditLogService::log("Email \"{$data['subject']}\" to {$row->name} ({$r['recipients']} people)" . ($r['sent'] ? '' : ' — held, Testing Mode'));

        if (!$r['sent']) {
            return back()->with('error', "Not sent: the system is in Testing Mode with emails switched off (Settings › System). The message to {$r['recipients']} people was saved in the history.");
        }
        $how = $r['delivery'] === 'group_address' ? "sent once to {$row->group_email}, which delivers it to the group" : "sent separately to each of {$r['recipients']} people, so no one sees anyone else's address";
        return back()->with($r['failed'] ? 'error' : 'success', "Message {$how}." . ($r['failed'] ? " {$r['failed']} could not be sent." : ''));
    }
}
