<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\LinklyTransaction;
use App\Models\RolePermission;
use App\Models\SciTransaction;
use App\Models\Setting;
use App\Services\EventCoordinatorLevel;
use App\Services\EventDonationBreakdown;
use App\Services\LinklyConfigService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The fullscreen per-event "console": donations table, quick entry, and a mini dashboard
 * for one event at a time. Reachable by Admin, by any role RolePermission grants 'events'
 * view to (e.g. Committee), or by an Event Coordinator scoped to just this event via the
 * event_coordinators pivot — mirrors the existing "route broader than capability, narrowed
 * inline" pattern already used everywhere else in this app.
 */
class EventConsoleController extends Controller
{
    public function show($eventId)
    {
        // {event} accepts a slug (every in-app link) or a raw numeric event_id (anything
        // bookmarked/printed before the slug existed) — resolve once up front so every
        // lookup below can keep working off the numeric id as it always has.
        $resolvedEvent = Event::where('slug', $eventId)->first() ?? Event::find($eventId);
        if (!$resolvedEvent) {
            abort(404, 'Event not found.');
        }
        $eventId = $resolvedEvent->event_id;

        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        // A coordinator's level (view/entry/admin/pos) — null if they're not a coordinator
        // for this event at all. Every capability below is derived from this single lookup.
        $coordinatorLevel = $activeRole === 'Event Coordinator'
            ? EventCoordinatorLevel::of((int) $eventId, $user->id)
            : null;

        // A pos-level coordinator never gets the general console — only the dedicated POS
        // page. Send them there instead of a bare 403 if they land on this URL somehow.
        if ($coordinatorLevel === 'pos') {
            return redirect()->route('admin.events.pos', $eventId);
        }

        $isCoordinatorForEvent = $coordinatorLevel !== null;

        if (!($activeRole === 'Admin' || RolePermission::can($activeRole, 'events', 'view') || $isCoordinatorForEvent)) {
            abort(403, 'Unauthorized access.');
        }

        $breakdown = EventDonationBreakdown::forEvent((int) $eventId);
        if (!$breakdown['event']) {
            abort(404, 'Event not found.');
        }

        $event = $breakdown['event'];
        $options = $breakdown['options'];
        $rows = $breakdown['rows'];

        // Tags each row with whichever settlement claimed it (or null — still in the
        // current, unsettled period) — lets the All Transactions pane's own Settlement
        // filter work entirely client-side over these already-rendered rows. See
        // CashSettlementService::settlementKeyMap()'s own docblock.
        $settlementKeyMap = \App\Services\CashSettlementService::settlementKeyMap('event', $event->event_id);
        $rows->each(function ($row) use ($settlementKeyMap) {
            $row->settlement_id = $settlementKeyMap[$row->donation_type . ':' . $row->id] ?? null;
        });

        // Partial Pledge Payments: "paid" = any money received (Paid, plus the received part
        // of a Partially Paid pledge) and "pending" = anything still owed (Pending, Pledge,
        // plus a Partially Paid pledge's outstanding balance) — see DonationTotals. With no
        // Pledge/Partially Paid rows this is exactly the old Paid/Pending split.
        $paidRows = $rows->filter(fn ($r) => \App\Services\DonationTotals::hasReceived($r));
        $pendingRows = $rows->filter(fn ($r) => \App\Services\DonationTotals::isOpen($r));
        $receivedOf = fn ($r) => \App\Services\DonationTotals::received($r);
        $todayRows = $paidRows->where('donation_date', now()->toDateString());
        // A rough donor headcount: distinct devotees by id, distinct guests by whichever
        // identifying detail they gave (email, else mobile, else just their name) — good
        // enough for an at-a-glance summary tile, not a dedupe-for-billing guarantee.
        $totalDonors = $paidRows->map(fn ($r) => $r->donation_type === 'devotee'
            ? 'devotee:' . $r->devotee_id
            : 'guest:' . strtolower(trim($r->email ?: $r->mobile ?: $r->display_name)))->unique()->count();
        // Normalizes the guest/devotee payment-method naming difference (guest uses "Bank",
        // devotee uses "Bank Transfer") into one bucket, matching the Excel summary sheet.
        $normalizeMethod = fn (?string $m) => in_array(trim((string) $m), ['Bank', 'Bank Transfer'], true)
            ? 'Bank Transfer'
            : (trim((string) $m) ?: 'Unspecified');

        // A partially paid pledge contributes its option split scaled by the share received.
        $receivedShare = fn ($r) => (float) $r->amount > 0 ? $receivedOf($r) / (float) $r->amount : 0;
        $methodTotals = [];
        foreach ($paidRows as $r) {
            foreach (\App\Services\DonationTotals::receivedByMethod($r) as $m => $amt) {
                $key = $normalizeMethod($m);
                $methodTotals[$key] = ($methodTotals[$key] ?? 0) + $amt;
            }
        }

        $summary = [
            'paid_total' => $paidRows->sum($receivedOf),
            'paid_count' => $paidRows->count(),
            'pending_total' => $pendingRows->sum(fn ($r) => \App\Services\DonationTotals::outstanding($r)),
            'pending_count' => $pendingRows->count(),
            'donation_count' => $rows->count(),
            'today_total' => $todayRows->sum($receivedOf),
            'total_donors' => $totalDonors,
            'option_totals' => $options->mapWithKeys(fn ($opt) => [
                $opt->id => $paidRows->sum(fn ($r) => ($r->option_amounts[$opt->id] ?? 0) * $receivedShare($r)),
            ]),
            'method_totals' => collect($methodTotals),
        ];

        // Donation Trend (Dashboard) — paid totals bucketed by week (last 8) and by month
        // (last 6), so a coordinator can see whether giving is picking up or slowing down
        // without opening the full table. Dates parsed once and reused across both buckets
        // rather than re-parsing donation_date on every week/month comparison.
        $paidRowsWithDate = $paidRows->map(fn ($r) => (object) ['amount' => $receivedOf($r), 'date' => \Carbon\Carbon::parse($r->donation_date)]);
        $weeklyTrend = collect(range(7, 0))->map(function ($weeksAgo) use ($paidRowsWithDate) {
            $weekStart = now()->subWeeks($weeksAgo)->startOfWeek();
            $weekEnd = now()->subWeeks($weeksAgo)->endOfWeek();
            return [
                'label' => $weekStart->format('d M'),
                'total' => $paidRowsWithDate->filter(fn ($r) => $r->date->between($weekStart, $weekEnd))->sum('amount'),
            ];
        });
        $monthlyTrend = collect(range(5, 0))->map(function ($monthsAgo) use ($paidRowsWithDate) {
            $monthStart = now()->subMonths($monthsAgo)->startOfMonth();
            $monthEnd = now()->subMonths($monthsAgo)->endOfMonth();
            return [
                'label' => $monthStart->format('M Y'),
                'total' => $paidRowsWithDate->filter(fn ($r) => $r->date->between($monthStart, $monthEnd))->sum('amount'),
            ];
        });

        $devotees = DB::table('devotees')
            ->join('users', 'devotees.user_id', '=', 'users.id')
            ->select('devotees.devotee_id', 'users.name', 'users.email', 'users.mobile')
            ->orderBy('users.name')
            ->get();

        // Settings › Payment methods is the one list (App\Services\PaymentMethods); an
        // event's own list can only narrow it — a method switched off globally is gone here too.
        $enabledPaymentMethods = \App\Services\PaymentMethods::offline();
        $globalPaymentMethods = \App\Services\PaymentMethods::enabled();
        $effectivePaymentMethods = \App\Services\PaymentMethods::within($event->paymentMethodsOverride());

        // Other events this user can switch to from the topbar — Admin/Committee see every
        // event, an Event Coordinator only the ones they're assigned to.
        if ($activeRole === 'Event Coordinator') {
            $switchableEvents = DB::table('event_coordinators')
                ->join('events', 'event_coordinators.event_id', '=', 'events.event_id')
                ->where('event_coordinators.user_id', $user->id)
                ->where('events.event_id', '!=', $event->event_id)
                ->orderBy('events.event_date')
                ->select('events.event_id', 'events.event_name', 'events.slug')
                ->get();
        } else {
            $switchableEvents = DB::table('events')
                ->where('event_id', '!=', $event->event_id)
                ->orderBy('event_date')
                ->select('event_id', 'event_name', 'slug')
                ->get();
        }

        $eventOptionsForJs = $options->map(fn ($o) => [
            'id' => $o->id,
            'label' => $o->label,
            'amount' => $o->amount === null ? null : (float) $o->amount,
            'allow_quantity' => (bool) $o->allow_quantity,
        ])->values();

        // event-view coordinators get Dashboard + All Donations only; event-entry adds
        // donation entry/edit/approve; event-admin adds Settings and coordinator management.
        $canAddDonation = $activeRole === 'Admin' || RolePermission::can($activeRole, 'donations', 'add') || EventCoordinatorLevel::atLeast($coordinatorLevel, 'entry');
        $canEditDonation = $activeRole === 'Admin' || RolePermission::can($activeRole, 'donations', 'edit') || EventCoordinatorLevel::atLeast($coordinatorLevel, 'entry');
        $canDeleteDonation = $activeRole === 'Admin' || RolePermission::can($activeRole, 'donations', 'delete') || EventCoordinatorLevel::atLeast($coordinatorLevel, 'entry');
        // Event settings (donation options, contacts, gallery, status, etc.) — only an
        // event-admin coordinator gets this, not event-entry/event-view.
        $canEditEvent = $activeRole === 'Admin' || RolePermission::can($activeRole, 'events', 'edit') || EventCoordinatorLevel::atLeast($coordinatorLevel, 'admin');
        // Managing this event's own coordinators — the system Admin always can; an
        // event-admin coordinator can too, but only to add/remove entry/view coordinators
        // (never grant admin — that stays an Admin-only action via Manage Events).
        $canManageEventCoordinators = $activeRole === 'Admin' || EventCoordinatorLevel::atLeast($coordinatorLevel, 'admin');

        $eventCoordinators = collect();
        $allUsersForCoordinators = collect();
        if ($canManageEventCoordinators) {
            $eventCoordinators = DB::table('event_coordinators')
                ->join('users', 'event_coordinators.user_id', '=', 'users.id')
                ->where('event_coordinators.event_id', $event->event_id)
                ->select('users.id', 'users.name', 'users.email', 'users.username', 'users.status', 'users.last_login_at', 'users.last_reset_email_sent_at', 'event_coordinators.level')
                ->orderBy('users.name')
                ->get();

            $allUsersForCoordinators = DB::table('users')->select('id', 'name', 'email')->orderBy('name')->get();
        }

        // The Logs pane is an event-admin-only view (same ceiling as coordinator management)
        // — event-entry/event-view coordinators run donations day-to-day but don't get to
        // audit who did what. Capped at the 200 most recent entries; this is a console pane,
        // not the full paginated admin-wide log viewer (see LogController).
        $canViewEventLogs = $canManageEventCoordinators;
        $eventLogs = collect();
        if ($canViewEventLogs) {
            $eventLogs = DB::table('audit_logs')
                ->leftJoin('users', 'audit_logs.performed_by', '=', 'users.id')
                ->where('audit_logs.event_id', $event->event_id)
                ->select('audit_logs.action', 'audit_logs.ip_address', 'audit_logs.created_at', 'users.name as performed_by_name')
                ->orderBy('audit_logs.created_at', 'desc')
                ->limit(200)
                ->get();
        }

        // EFTPOS/Linkly accreditation pane — event-admin only (same tier as Settings/
        // Coordinators/Logs above). The terminal itself is a single shared resource (not
        // per-event), so pairing status/mode/Cloud ID are global; only the recent
        // transactions list is scoped to this event.
        $linklyTransactions = collect();
        $sciTransactions = collect();
        $eftTransactions = collect();
        if ($canEditEvent) {
            // Purchase/refund only — a Logon proves nothing about money moving and just
            // clutters a list that's meant to be this event's actual payment history.
            $linklyTransactions = LinklyTransaction::with('eftTerminal')->where('event_id', $event->event_id)
                ->whereIn('txn_type', ['purchase', 'refund'])
                ->orderBy('created_at', 'desc')
                ->limit(50)
                ->get();
            // Combined Linkly + mx51 view — the two tables have different columns/status
            // vocabularies, so each row carries its own 'provider' tag and the blade branches
            // on that rather than trying to force one shared shape onto both.
            $sciTransactions = SciTransaction::with('eftTerminal')
                ->where('event_id', $event->event_id)
                ->orderBy('created_at', 'desc')
                ->limit(50)
                ->get();
            $eftTransactions = $linklyTransactions->map(fn ($t) => (object) ['provider' => 'linkly', 'txn' => $t, 'created_at' => $t->created_at])
                ->concat($sciTransactions->map(fn ($t) => (object) ['provider' => 'cba_sci', 'txn' => $t, 'created_at' => $t->created_at]))
                ->sortByDesc('created_at')
                ->take(50)
                ->values();
        }
        // "All Donations" (below) folds the EFT purchase/refund history in directly instead
        // of keeping a second, overlapping transactions table on the EFTPOS pane — an
        // approved purchase's own donation row already IS that transaction, so it's looked
        // up here (by donation_id) purely to show its provider/terminal/reference and offer
        // Refund inline, never duplicated as a second row. A refund itself has no donation
        // row of its own (see CbaSciController::refund()/DonationController::refundEftCharge()
        // — it just flips the original donation to 'Cancelled'), and a purchase that never
        // became a donation (declined/cancelled/abandoned) has no row anywhere else — both
        // are shown as their own "orphan" rows so that history isn't lost from the merge.
        // Keyed by "donation_type:donation_id" rather than the bare id — devotee and guest
        // donations are separate tables that both restart their auto-increment from 1, so a
        // bare id would risk matching one type's row against the other type's transaction.
        $linklyPurchaseByDonation = $linklyTransactions->where('txn_type', 'purchase')->keyBy(fn ($t) => $t->donation_type . ':' . $t->donation_id);
        $sciPurchaseByDonation = $sciTransactions->where('txn_type', 'purchase')->keyBy(fn ($t) => $t->donation_type . ':' . $t->donation_id);
        $eftOrphanRows = $eftTransactions->filter(fn ($row) => $row->txn->txn_type === 'refund' || !$row->txn->donation_id)->values();

        // Terminals are a shared, independently-pairable registry, not one-per-event (see
        // App\Models\EftTerminal) — the console's own "EFT Terminal Settings" pane
        // @include's the exact same registry partial the standalone settings page and Admin
        // Settings do (see admin.partials.eft-terminal-registry), so pairing/adding a
        // terminal is implemented exactly once regardless of where it's reached from.
        // selfHeal: true — an operator opening this pane is specifically looking at pairing
        // status, so it must never show a terminal as still "Paired" after it was unpaired
        // from the POS's own terminal picker (or any other console) in the meantime; see
        // EftTerminalRegistryView::selfHealSciPairings()'s own docblock.
        $eftRegistryData = \App\Services\EftTerminalRegistryView::data(selfHeal: true);
        $eftTerminals = $eftRegistryData['eftTerminals'];
        $linklyMode = $eftRegistryData['linklyMode'];
        $cbaSciMode = $eftRegistryData['cbaSciMode'];
        $activeTerminals = $eftRegistryData['activeTerminals'];
        $inactiveTerminals = $eftRegistryData['inactiveTerminals'];
        $allOperational = $eftRegistryData['allOperational'];
        // Same admin tier as $canEditEvent — the registry partial's own Set Default/Remove
        // actions must stay literal-Admin-only regardless of who can reach this pane.
        $canManageRegistryLevel = \App\Services\EftTerminalAccess::canManageRegistry($user, $activeRole);
        $isSystemAdmin = $activeRole === 'Admin';

        // Cash Banking pane — its own gate, broader than $canEditEvent: an entry (and,
        // via the POS page, pos) level coordinator can settle the till too, just without
        // seeing past settlements — see CashSettlementService::canSettle()/canViewHistory().
        $canSettleCash = \App\Services\CashSettlementService::canSettle('event', $event->event_id, $user, $activeRole);
        $canViewCashHistory = \App\Services\CashSettlementService::canViewHistory('event', $event->event_id, $user, $activeRole);
        $cashPreview = null;
        $cashBankings = collect();
        $cashSettlements = collect();
        $currentTransactions = collect();
        $lastSettlementDate = null;
        if ($canSettleCash) {
            $cashPane = \App\Services\CashSettlementService::paneData('event', $event->event_id, $canViewCashHistory);
            $cashPreview = $cashPane['cashPreview'];
            $cashBankings = $cashPane['cashBankings'];
            $cashSettlements = $cashPane['cashSettlements'];
            $currentTransactions = $cashPane['currentTransactions'];
            $lastSettlementDate = $cashPane['lastSettlementDate'];
        }
        // Same bar $canEditDonation already uses — the current-period Cash transactions
        // list in the Settle Till widget reuses the exact same edit capability/routes, so
        // whoever can edit a donation at all can edit one from in there too.
        $canEditCurrentTransactions = $canEditDonation;

        $temple = Setting::templeBranding();

        // Ticket sales (event_ticket_* tables) shown beside the donations: dashboard tiles and
        // the All Transactions "Tickets" tab. Null when the event has no ticketing.
        $ticketSummary = \App\Services\EventTicketPortalSummary::forEvent($event);
        $canOpenTickets = $ticketSummary && \App\Services\EventTicketAccess::canView($event, $user);

        return view('admin.event-console', compact(
            'ticketSummary',
            'canOpenTickets',
            'event',
            'options',
            'rows',
            'summary',
            'weeklyTrend',
            'monthlyTrend',
            'cashPreview',
            'cashBankings',
            'cashSettlements',
            'currentTransactions',
            'lastSettlementDate',
            'canSettleCash',
            'canViewCashHistory',
            'canEditCurrentTransactions',
            'devotees',
            'enabledPaymentMethods',
            'globalPaymentMethods',
            'effectivePaymentMethods',
            'switchableEvents',
            'eventOptionsForJs',
            'canAddDonation',
            'canEditDonation',
            'canDeleteDonation',
            'canEditEvent',
            'canManageEventCoordinators',
            'eventCoordinators',
            'allUsersForCoordinators',
            'canViewEventLogs',
            'eventLogs',
            'activeRole',
            'temple',
            'linklyTransactions',
            'sciTransactions',
            'eftTransactions',
            'linklyPurchaseByDonation',
            'sciPurchaseByDonation',
            'eftOrphanRows',
            'eftTerminals',
            'activeTerminals',
            'inactiveTerminals',
            'allOperational',
            'canManageRegistryLevel',
            'isSystemAdmin',
            'linklyMode',
            'cbaSciMode'
        ));
    }
}
