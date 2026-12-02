<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Sign-in access for the committee roster (committee_term_members).
 *
 * Only the CURRENT term gives access. Each member of it with an email address gets:
 *   - a user (an existing one with the same email or mobile, else a new one, emailed a
 *     link to set a password — AccountSetupService), and
 *   - the Committee role (a `committees` row holding their position), plus their
 *     position's own role when it has one (Treasurer → Accountant).
 * What the roster grants is remembered on the member (granted_roles), so when the term
 * ends or the member leaves, exactly those grants are taken back — a role the person held
 * before (e.g. they were already an Accountant) is never touched, and the user account is
 * never deleted: someone whose main role was Committee simply becomes a Devotee again.
 */
class CommitteeAccess
{
    /** Roles a position may add on top of Committee (each has its own grant table). */
    public const POSITION_ROLES = ['Committee' => 'Committee only', 'Accountant' => 'Committee + Accountant'];

    /**
     * Bring one member's access in line with the roster. Returns a short note for the
     * flash message, and the setup link when it could not be emailed.
     *
     * @return array{note: string, setup_url: ?string}
     */
    public static function sync(object $member): array
    {
        $term = DB::table('committee_terms')->find($member->term_id);
        if (!$term || !$term->is_current || $member->left_on) {
            self::revoke($member);
            return ['note' => 'No sign-in: only the current committee has access.', 'setup_url' => null];
        }
        if (!$member->email) {
            return ['note' => 'No email address, so no sign-in was set up.', 'setup_url' => null];
        }

        $position = $member->position_id ? DB::table('committee_positions')->find($member->position_id) : null;
        $roles = ['Committee'];
        if ($position && $position->access_role !== 'Committee' && isset(User::grantTables()[$position->access_role])) {
            $roles[] = $position->access_role;
        }

        $user = $member->user_id ? User::find($member->user_id) : null;
        $user ??= User::where('email', $member->email)->first()
            ?? ($member->mobile ? User::where('mobile', $member->mobile)->first() : null);
        $created = false;
        if (!$user) {
            $user = User::create([
                'name' => $member->name,
                'email' => $member->email,
                'mobile' => $member->mobile ?: null,
                'password' => Hash::make(Str::random(40)),
                'role' => 'Committee',
                'status' => 'Active',
            ]);
            DB::table('users')->where('id', $user->id)->update(['must_change_password' => 1, 'email_verified_at' => now()]);
            $created = true;
        }

        $granted = json_decode((string) $member->granted_roles, true) ?: [];
        foreach ($roles as $role) {
            $table = User::grantTables()[$role];
            $exists = DB::table($table)->where('user_id', $user->id)->exists();
            if (!$exists) {
                $fields = $role === 'Committee' ? ['position' => $position->title ?? null] : [];
                RoleGrantService::grant($user->id, $role, $fields);
                $granted[] = $role;
            } elseif ($role === 'Committee') {
                DB::table('committees')->where('user_id', $user->id)->update(['position' => $position->title ?? null, 'updated_at' => now()]);
            }
        }
        // A role the position no longer gives (position changed) is taken back.
        foreach (array_diff($granted, $roles) as $old) {
            self::takeBack($user->id, $old, $member->id);
        }
        $granted = array_values(array_unique(array_intersect($granted, $roles)));

        DB::table('committee_term_members')->where('id', $member->id)->update([
            'user_id' => $user->id, 'granted_roles' => json_encode($granted), 'updated_at' => now(),
        ]);

        if ($created) {
            $setup = AccountSetupService::sendPasswordSetupLink($user);
            return [
                'note' => 'Sign-in created' . ($setup['emailed'] ? ' and a link to set a password was emailed.' : '.'),
                'setup_url' => $setup['show_link'] ? $setup['url'] : null,
            ];
        }
        return ['note' => 'Signs in with their existing password, as ' . implode(' / ', $roles) . '.', 'setup_url' => null];
    }

    /** Take back what the roster granted this member (term ended, member left or removed). */
    public static function revoke(object $member): void
    {
        $granted = json_decode((string) $member->granted_roles, true) ?: [];
        if ($member->user_id) {
            foreach ($granted as $role) {
                self::takeBack($member->user_id, $role, $member->id);
            }
        }
        DB::table('committee_term_members')->where('id', $member->id)->update(['granted_roles' => json_encode([]), 'updated_at' => now()]);
    }

    /**
     * Make $termId the current committee: the outgoing term's access is taken back (except
     * for people continuing into the new one), and every new member is given theirs.
     *
     * @return array<int, array{name: string, note: string, setup_url: ?string}>
     */
    public static function makeCurrent(int $termId): array
    {
        DB::table('committee_terms')->update(['is_current' => false]);
        DB::table('committee_terms')->where('id', $termId)->update(['is_current' => true, 'updated_at' => now()]);

        foreach (DB::table('committee_term_members')->where('term_id', '!=', $termId)->whereNotNull('granted_roles')->get() as $m) {
            if ((json_decode((string) $m->granted_roles, true) ?: []) !== []) {
                self::revoke($m);
            }
        }

        $notes = [];
        foreach (DB::table('committee_term_members')->where('term_id', $termId)->whereNull('left_on')->get() as $m) {
            $notes[] = ['name' => $m->name] + self::sync($m);
        }
        return $notes;
    }

    /** Copy a term's roster into another (carry forward). Returns how many were copied. */
    public static function carryForward(int $fromTermId, int $toTermId): int
    {
        $count = 0;
        foreach (DB::table('committee_term_members')->where('term_id', $fromTermId)->whereNull('left_on')->orderBy('sort_order')->get() as $m) {
            DB::table('committee_term_members')->insert([
                'term_id' => $toTermId, 'position_id' => $m->position_id, 'user_id' => $m->user_id, 'temple_member_id' => $m->temple_member_id,
                'name' => $m->name, 'email' => $m->email, 'mobile' => $m->mobile, 'photo' => $m->photo, 'bio' => $m->bio,
                'joined_on' => null, 'granted_roles' => json_encode([]), 'sort_order' => $m->sort_order,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $count++;
        }
        return $count;
    }

    /**
     * Remove one role grant without ever deleting the user (unlike RoleGrantService::revoke
     * for a single-role person): if it was their main role, they fall back to the most
     * senior role they still hold, else Devotee. Skipped while another current-term roster
     * row for the same person still needs it.
     */
    private static function takeBack(int $userId, string $role, int $exceptMemberId): void
    {
        $stillNeeded = DB::table('committee_term_members as m')
            ->join('committee_terms as t', 't.id', '=', 'm.term_id')
            ->where('t.is_current', true)->whereNull('m.left_on')
            ->where('m.user_id', $userId)->where('m.id', '!=', $exceptMemberId)
            ->where('m.granted_roles', 'like', '%"' . $role . '"%')->exists();
        if ($stillNeeded) {
            return;
        }
        $table = User::grantTables()[$role] ?? null;
        if (!$table) {
            return;
        }
        DB::table($table)->where('user_id', $userId)->delete();

        $user = User::find($userId);
        if ($user && $user->role === $role) {
            $levels = \App\Models\RolePermission::levels();
            $remaining = array_values(array_diff($user->grantedRoles(), [$role, 'Devotee']));
            usort($remaining, fn ($a, $b) => ($levels[$a] ?? PHP_INT_MAX) <=> ($levels[$b] ?? PHP_INT_MAX));
            DB::table('users')->where('id', $userId)->update(['role' => $remaining[0] ?? 'Devotee', 'updated_at' => now()]);
        }
    }
}
