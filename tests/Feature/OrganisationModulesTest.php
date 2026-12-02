<?php

namespace Tests\Feature;

use App\Mail\GroupMessageMail;
use App\Models\Setting;
use App\Models\User;
use App\Services\CommitteeAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * v3.8 Organisation modules: the yearly committee (with sign-in access following the
 * current term), temple members and subscriptions, sub-committees with tasks, and email
 * groups.
 */
class OrganisationModulesTest extends TestCase
{
    private function admin(): User
    {
        return User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    private function as(User $u)
    {
        return $this->actingAs($u)->withSession(['active_role' => $u->role]);
    }

    private function position(string $title): int
    {
        return (int) DB::table('committee_positions')->where('title', $title)->value('id');
    }

    private function currentTerm(): object
    {
        return DB::table('committee_terms')->where('is_current', true)->first();
    }

    public function test_every_organisation_page_renders_for_admin_and_committee(): void
    {
        $admin = $this->admin();
        $sub = DB::table('subcommittees')->insertGetId(['name' => 'Kitchen', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['admin.committee.index', 'admin.members.index', 'admin.subcommittees.index', 'admin.email-groups.index'] as $r) {
            $this->as($admin)->get(route($r))->assertOk()->assertSee('class="adm-sidebar"', false);
        }
        $this->as($admin)->get(route('admin.subcommittees.show', $sub))->assertOk()->assertSee('Kitchen');

        $committee = User::factory()->create(['role' => 'Committee', 'mobile' => fake()->unique()->numerify('04########')]);
        DB::table('committees')->insert(['user_id' => $committee->id, 'position' => 'Secretary', 'created_at' => now(), 'updated_at' => now()]);
        $this->as($committee)->get(route('admin.subcommittees.index'))->assertOk();
        $this->as($committee)->get(route('admin.email-groups.index'))->assertOk();
        $this->as($committee)->get(route('admin.members.index'))->assertOk();
    }

    public function test_adding_a_member_to_the_current_term_gives_committee_and_position_access(): void
    {
        $admin = $this->admin();
        $term = $this->currentTerm();

        $this->as($admin)->post(route('admin.committee.members.store', $term->id), [
            'position_id' => $this->position('Treasurer'), 'name' => 'Tara Treasurer', 'email' => 'tara@example.com', 'mobile' => '0400111222',
        ])->assertRedirect();

        $user = User::where('email', 'tara@example.com')->first();
        $this->assertNotNull($user);
        $this->assertDatabaseHas('committees', ['user_id' => $user->id, 'position' => 'Treasurer']);
        $this->assertDatabaseHas('accountants', ['user_id' => $user->id]);
        $this->assertEqualsCanonicalizing(['Committee', 'Accountant', 'Devotee'], $user->grantedRoles());
    }

    public function test_a_new_term_carries_forward_and_making_it_current_moves_access(): void
    {
        $admin = $this->admin();
        $old = $this->currentTerm();
        $this->as($admin)->post(route('admin.committee.members.store', $old->id), ['position_id' => $this->position('President'), 'name' => 'Priya President', 'email' => 'priya@example.com']);
        $this->as($admin)->post(route('admin.committee.members.store', $old->id), ['position_id' => $this->position('Secretary'), 'name' => 'Sam Secretary', 'email' => 'sam@example.com']);
        $sam = User::where('email', 'sam@example.com')->first();
        $this->assertDatabaseHas('committees', ['user_id' => $sam->id]);

        // Next year: carry forward, then Sam steps down before the term starts.
        $this->as($admin)->post(route('admin.committee.terms.store'), [
            'name' => 'Next', 'starts_on' => now()->addYear()->toDateString(), 'copy_from' => $old->id,
        ])->assertRedirect();
        $next = DB::table('committee_terms')->where('name', 'Next')->first();
        $this->assertSame(2, DB::table('committee_term_members')->where('term_id', $next->id)->count());
        DB::table('committee_term_members')->where('term_id', $next->id)->where('email', 'sam@example.com')->delete();
        $this->as($admin)->post(route('admin.committee.members.store', $next->id), ['position_id' => $this->position('Secretary'), 'name' => 'Nila New', 'email' => 'nila@example.com']);
        $this->assertNull(User::where('email', 'nila@example.com')->first(), 'no access before the term is current');

        $this->as($admin)->post(route('admin.committee.terms.current', $next->id))->assertRedirect();

        $this->assertTrue((bool) DB::table('committee_terms')->where('id', $next->id)->value('is_current'));
        $this->assertDatabaseMissing('committees', ['user_id' => $sam->id]);
        $this->assertSame('Devotee', $sam->fresh()->role, 'the account is kept, the committee role taken back');
        $this->assertDatabaseHas('committees', ['user_id' => User::where('email', 'priya@example.com')->value('id')]);
        $this->assertDatabaseHas('committees', ['user_id' => User::where('email', 'nila@example.com')->value('id')]);
        // The old roster stays as the record of who served.
        $this->assertSame(2, DB::table('committee_term_members')->where('term_id', $old->id)->count());
    }

    public function test_a_role_held_before_joining_is_not_taken_away(): void
    {
        $acc = User::factory()->create(['role' => 'Accountant', 'email' => 'acc@example.com', 'mobile' => fake()->unique()->numerify('04########')]);
        DB::table('accountants')->insert(['user_id' => $acc->id, 'created_at' => now(), 'updated_at' => now()]);
        $term = $this->currentTerm();
        $id = DB::table('committee_term_members')->insertGetId(['term_id' => $term->id, 'position_id' => $this->position('Treasurer'), 'name' => 'Acc', 'email' => 'acc@example.com', 'granted_roles' => '[]', 'created_at' => now(), 'updated_at' => now()]);
        CommitteeAccess::sync(DB::table('committee_term_members')->find($id));
        $this->assertSame(['Committee'], json_decode(DB::table('committee_term_members')->where('id', $id)->value('granted_roles'), true));

        CommitteeAccess::revoke(DB::table('committee_term_members')->find($id));
        $this->assertDatabaseHas('accountants', ['user_id' => $acc->id]);
        $this->assertDatabaseMissing('committees', ['user_id' => $acc->id]);
        $this->assertSame('Accountant', $acc->fresh()->role);
    }

    public function test_temple_member_subscriptions_raise_and_payments(): void
    {
        $admin = $this->admin();
        $type = DB::table('member_types')->where('name', 'Family')->first();
        $life = DB::table('member_types')->where('is_life', true)->first();
        $this->as($admin)->post(route('admin.members.store'), ['name' => 'Kumar Family', 'member_type_id' => $type->id, 'status' => 'Active', 'email' => 'k@example.com', 'email_opt_in' => 1])->assertRedirect();
        $this->as($admin)->post(route('admin.members.store'), ['name' => 'Life Member', 'member_type_id' => $life->id, 'status' => 'Active'])->assertRedirect();
        $kumar = DB::table('temple_members')->where('name', 'Kumar Family')->first();
        $this->assertSame('M0001', $kumar->member_no);

        $year = \App\Http\Controllers\TempleMemberController::currentYear();
        $this->as($admin)->post(route('admin.members.raise'), ['year' => $year])->assertRedirect();
        $this->assertSame(1, DB::table('member_subscriptions')->where('year', $year)->count(), 'life members are not billed yearly');

        $this->as($admin)->post(route('admin.members.payment', $kumar->id), ['year' => $year, 'amount' => 40, 'payment_method' => 'Cash'])->assertRedirect();
        $this->assertSame('Part paid', DB::table('member_subscriptions')->where('member_id', $kumar->id)->value('status'));
        $this->as($admin)->post(route('admin.members.payment', $kumar->id), ['year' => $year, 'amount' => 60, 'payment_method' => 'Cash'])->assertRedirect();
        $sub = DB::table('member_subscriptions')->where('member_id', $kumar->id)->first();
        $this->assertSame('Paid', $sub->status);
        $this->assertEqualsWithDelta(100, $sub->amount_paid, 0.001);

        $page = $this->as($admin)->get(route('admin.members.index'))->assertOk();
        $page->assertViewHas('collected', fn ($v) => abs($v - 100) < 0.001);
        $this->as($admin)->get(route('admin.members.export'))->assertOk();
    }

    public function test_subcommittee_people_tasks_and_its_own_email_group(): void
    {
        $admin = $this->admin();
        $this->as($admin)->post(route('admin.subcommittees.store'), ['name' => 'Pongal festival', 'purpose' => 'Run Thai Pongal'])->assertRedirect();
        $sub = DB::table('subcommittees')->where('name', 'Pongal festival')->first();
        $this->assertDatabaseHas('email_groups', ['source' => 'subcommittee', 'source_id' => $sub->id, 'name' => 'Pongal festival']);

        $memberId = DB::table('temple_members')->insertGetId(['member_no' => 'M0100', 'name' => 'Lakshmi', 'email' => 'lak@example.com', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);
        $this->as($admin)->post(route('admin.subcommittees.people.store', $sub->id), ['source' => 'member', 'source_id' => $memberId, 'is_lead' => 1])->assertRedirect();
        $this->as($admin)->post(route('admin.subcommittees.people.store', $sub->id), ['source' => 'other', 'name' => 'Ravi Volunteer', 'email' => 'ravi@example.com'])->assertRedirect();
        $lead = DB::table('subcommittee_members')->where('subcommittee_id', $sub->id)->where('is_lead', true)->first();
        $this->assertSame('Lakshmi', $lead->name);

        $this->as($admin)->post(route('admin.subcommittees.tasks.store', $sub->id), ['title' => 'Book the hall', 'assignee_id' => $lead->id, 'due_on' => now()->addWeek()->toDateString()])->assertRedirect();
        $task = DB::table('subcommittee_tasks')->where('title', 'Book the hall')->first();
        $this->as($admin)->post(route('admin.subcommittees.tasks.status', [$sub->id, $task->id]), ['status' => 'Done'])->assertRedirect();
        $this->assertNotNull(DB::table('subcommittee_tasks')->where('id', $task->id)->value('completed_at'));

        $group = DB::table('email_groups')->where('source', 'subcommittee')->where('source_id', $sub->id)->first();
        $this->assertSame(['lak@example.com', 'ravi@example.com'], \App\Services\EmailGroups::recipients($group)->pluck('email')->sort()->values()->all());
    }

    public function test_group_email_goes_to_each_person_separately_or_once_to_the_group_address(): void
    {
        Mail::fake();
        Setting::set('system_mode', 'Live Mode');
        $admin = $this->admin();
        $this->as($admin)->post(route('admin.email-groups.store'), ['name' => 'Volunteers', 'people' => "Anu <anu@example.com>\nbala@example.com, not-an-email"])->assertRedirect();
        $group = DB::table('email_groups')->where('name', 'Volunteers')->first();
        $this->assertSame(2, DB::table('email_group_members')->where('email_group_id', $group->id)->count());

        $this->as($admin)->post(route('admin.email-groups.send', $group->id), ['subject' => 'Roster', 'body' => 'See you Saturday'])->assertRedirect();
        Mail::assertSent(GroupMessageMail::class, 2);
        Mail::assertSent(GroupMessageMail::class, fn ($m) => count($m->to) === 1 && $m->to[0]['address'] === 'anu@example.com');

        DB::table('email_groups')->where('id', $group->id)->update(['group_email' => 'volunteers@example.org']);
        $this->as($admin)->post(route('admin.email-groups.send', $group->id), ['subject' => 'Again', 'body' => 'Hello']);
        Mail::assertSent(GroupMessageMail::class, fn ($m) => $m->to[0]['address'] === 'volunteers@example.org');
        Mail::assertSent(GroupMessageMail::class, 3);
        $this->assertSame(2, DB::table('email_messages')->count());
    }

    public function test_emails_are_held_in_testing_mode(): void
    {
        Mail::fake();
        Setting::set('system_mode', 'Testing Mode');
        Setting::set('testing_email_handling', 'Do Not Send Emails');
        $admin = $this->admin();
        $group = DB::table('email_groups')->where('source', 'committee')->first();

        $this->as($admin)->post(route('admin.email-groups.send', $group->id), ['subject' => 'Meeting', 'body' => 'Tuesday'])->assertSessionHas('error');
        Mail::assertNothingSent();
        $this->assertSame('held', DB::table('email_messages')->value('delivery'));
    }

    public function test_the_sample_seeder_fills_every_module_and_can_run_twice(): void
    {
        $this->seed(\Database\Seeders\OrganisationSampleSeeder::class);
        $this->seed(\Database\Seeders\OrganisationSampleSeeder::class);

        $this->assertSame(30, DB::table('temple_members')->count());
        $this->assertSame(2, DB::table('committee_terms')->count());
        $this->assertSame(3, DB::table('subcommittees')->count());
        $this->assertGreaterThan(50, DB::table('member_subscriptions')->count());
        $this->assertSame(7, DB::table('committee_term_members')->where('term_id', $this->currentTerm()->id)->count());

        $admin = $this->admin();
        foreach (['admin.committee.index', 'admin.members.index', 'admin.subcommittees.index', 'admin.email-groups.index'] as $r) {
            $this->as($admin)->get(route($r))->assertOk();
        }
        $this->as($admin)->get(route('admin.subcommittees.show', DB::table('subcommittees')->value('id')))->assertOk();
    }
}
