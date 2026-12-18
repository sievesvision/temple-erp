<?php

namespace App\Services;

use App\Mail\GroupMessageMail;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Who is in an email group, and sending to it.
 *
 * Built-in groups follow their source, so they are always up to date:
 *   committee     the current committee term (members who haven't left)
 *   members       active temple members who accept emails
 *   devotees      every registered devotee with an email address
 *   subcommittee  the people in that sub-committee
 * A custom group lists its own addresses (email_group_members).
 *
 * Sending never exposes one person's address to another: a group with its own address (a
 * Google Workspace group, once set up) gets one email at that address and Workspace
 * delivers it; otherwise every person gets their own separate copy.
 */
class EmailGroups
{
    public const SOURCES = [
        'committee' => 'Current committee',
        'members' => 'Temple members',
        'devotees' => 'All devotees',
        'subcommittee' => 'Sub-committee',
        'custom' => 'Custom list',
    ];

    /** @return Collection<int, object{name: ?string, email: string}> */
    public static function recipients(object $group): Collection
    {
        $rows = match ($group->source) {
            'committee' => DB::table('committee_term_members as m')->join('committee_terms as t', 't.id', '=', 'm.term_id')
                ->where('t.is_current', true)->whereNull('m.left_on')->whereNotNull('m.email')->select('m.name', 'm.email')->get(),
            'members' => DB::table('temple_members')->where('status', 'Active')->where('email_opt_in', true)->whereNotNull('email')->select('name', 'email')->get(),
            'devotees' => DB::table('devotees')->join('users', 'users.id', '=', 'devotees.user_id')->whereNotNull('users.email')->select('users.name', 'users.email')->get(),
            'subcommittee' => DB::table('subcommittee_members')->where('subcommittee_id', $group->source_id)->whereNotNull('email')->select('name', 'email')->get(),
            default => DB::table('email_group_members')->where('email_group_id', $group->id)->select('name', 'email')->get(),
        };

        return $rows->filter(fn ($r) => filter_var(trim((string) $r->email), FILTER_VALIDATE_EMAIL))
            ->unique(fn ($r) => strtolower(trim($r->email)))
            ->map(fn ($r) => (object) ['name' => $r->name, 'email' => trim($r->email)])
            ->values();
    }

    /** Emails are held back in Testing Mode unless Settings says to send them. */
    public static function sendingAllowed(): bool
    {
        return Setting::get('system_mode', 'Testing Mode') !== 'Testing Mode'
            || Setting::get('testing_email_handling', 'Do Not Send Emails') === 'Send Emails';
    }

    /**
     * Send (or, in Testing Mode, record without sending) a message to a group.
     *
     * @return array{delivery: string, recipients: int, failed: int, sent: bool}
     */
    public static function send(object $group, string $subject, string $body, ?int $userId): array
    {
        $people = self::recipients($group);
        $delivery = $group->group_email ? 'group_address' : 'individual';
        $allowed = self::sendingAllowed();
        $failed = 0;

        if ($allowed) {
            if ($group->group_email) {
                try {
                    Mail::to($group->group_email)->send(new GroupMessageMail($subject, $body, $group->name));
                } catch (\Throwable $e) {
                    $failed = 1;
                }
            } else {
                foreach ($people as $p) {
                    try {
                        Mail::to($p->email, $p->name)->send(new GroupMessageMail($subject, $body, $group->name));
                    } catch (\Throwable $e) {
                        $failed++;
                    }
                }
            }
        }

        DB::table('email_messages')->insert([
            'email_group_id' => $group->id, 'group_name' => $group->name, 'subject' => $subject, 'body' => $body,
            'delivery' => $allowed ? $delivery : 'held',
            'recipients' => $group->group_email ? max(1, $people->count()) : $people->count(),
            'failed' => $failed, 'sent_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['delivery' => $delivery, 'recipients' => $people->count(), 'failed' => $failed, 'sent' => $allowed];
    }
}
