<?php

namespace App\Http\Controllers;

use App\Models\EftTerminal;
use App\Models\LinklyTransaction;
use App\Models\RolePermission;
use App\Models\SciTransaction;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketOrder;
use App\Models\TicketOrderItem;
use App\Models\TicketStub;
use App\Services\AuditLogService;
use App\Services\LinklyEftService;
use App\Services\TicketControllerLevel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * A standalone ticket-selling module (not tied to any Event) — a temple-wide catalog of
 * sellable ticket types, a dedicated POS page to sell them, and a management view of past
 * orders. Mirrors the shape of the donations module (Event -> EventDonationOption ->
 * donation_selections becomes here just Ticket -> TicketOrder -> TicketOrderItem ->
 * TicketStub) but is entirely separate from it. Permission resource: 'tickets' (see
 * RolePermission::resources()).
 */
class TicketController extends Controller
{
    private function activeRole()
    {
        $user = Auth::user();
        return $user ? session('active_role', $user->role) : null;
    }

    /**
     * A Ticket Controller's tier for the current user — null if the active role isn't
     * Ticket Controller at all (e.g. an Admin/Committee user viewing the console).
     */
    private function controllerLevel($user, ?string $activeRole): ?string
    {
        return $activeRole === 'Ticket Controller' ? TicketControllerLevel::of($user->id) : null;
    }

    /**
     * The full Ticket Console (Settings/catalog, Sales, EFTPOS, Ticket Controllers) —
     * reachable by Admin, by any role RolePermission grants 'tickets' view to (e.g.
     * Committee), or by a Ticket Controller at 'admin' level. A view/entry-level Ticket
     * Controller never sees the console at all — they land straight on the POS page instead,
     * mirroring EventConsoleController::show()'s pos-level redirect for Event Coordinator.
     */
    private function canManageTicketConsole($user, ?string $activeRole, ?string $controllerLevel = null): bool
    {
        if ($activeRole === 'Admin' || RolePermission::can($activeRole, 'tickets', 'edit')) {
            return true;
        }

        return TicketControllerLevel::atLeast($controllerLevel ?? $this->controllerLevel($user, $activeRole), 'admin');
    }

    /**
     * Manage Tickets — the Ticket Console (catalog, sales, EFTPOS, controller assignment).
     * A view/entry-level Ticket Controller is redirected straight to the POS page (see
     * TicketControllerLevel) since the console itself is an admin-tier concern.
     */
    public function manageTickets(Request $request)
    {
        $user = Auth::user();
        $activeRole = $this->activeRole();
        $controllerLevel = $this->controllerLevel($user, $activeRole);

        if (in_array($controllerLevel, ['view', 'entry'], true)) {
            return redirect()->route('admin.tickets.pos');
        }

        if (!$activeRole || !(RolePermission::can($activeRole, 'tickets', 'view') || $this->canManageTicketConsole($user, $activeRole, $controllerLevel))) {
            abort(403, 'Unauthorized access.');
        }

        $tickets = Ticket::orderBy('sort_order')->orderBy('name')->get();
        $canManageConsole = $this->canManageTicketConsole($user, $activeRole, $controllerLevel);
        $canEdit = RolePermission::can($activeRole, 'tickets', 'edit') || $canManageConsole;
        $canAdd = RolePermission::can($activeRole, 'tickets', 'add') || $canManageConsole;
        $canDelete = RolePermission::can($activeRole, 'tickets', 'delete') || $canManageConsole;

        $orders = TicketOrder::with(['items', 'seller'])->orderByDesc('created_at')->get();

        // Tags each order with which settlement (if any) already claimed it — same
        // mechanism EventConsoleController uses for donations (CashSettlementService::
        // settlementKeyMap()'s own docblock). 'ticket_order' is the literal type string
        // CashSettlementService::run() stores for this scope (see its own transaction_refs
        // snapshot), never the event scope's donation_type.
        $settlementKeyMap = \App\Services\CashSettlementService::settlementKeyMap('tickets', null);
        $orders->each(function ($order) use ($settlementKeyMap) {
            $order->settlement_id = $settlementKeyMap['ticket_order:' . $order->id] ?? null;
        });

        $totalSold = $orders->where('payment_status', 'Paid')->sum('total_amount');

        $todayTotal = $orders->where('payment_status', 'Paid')
            ->where('order_date', now()->toDateString())
            ->sum('total_amount');

        // Terminals are a shared, independently-pairable registry (see App\Models\
        // EftTerminal), not one-per-module — the console's own "EFT Terminal Settings" pane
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
        $canManageRegistryLevel = \App\Services\EftTerminalAccess::canManageRegistry($user, $activeRole);
        $isSystemAdmin = $activeRole === 'Admin';

        // Ticket-related Linkly transactions only — this is the shared terminal, but the
        // console should only ever show what's relevant to ticket sales (event_id is
        // always null for these, since Tickets isn't event-scoped). Purchase/refund only —
        // a Logon proves nothing about money moving and just clutters a payment history.
        $linklyTransactions = LinklyTransaction::with('eftTerminal')->whereNull('event_id')
            ->where('donation_type', 'ticket_order')
            ->whereIn('txn_type', ['purchase', 'refund'])
            ->orderByDesc('created_at')
            ->limit(200)
            ->get();

        // Combined Linkly + mx51 view — see EventConsoleController::show()'s identical
        // pattern; the two tables have different columns/status vocabularies, so each row
        // carries its own 'provider' tag rather than forcing one shared shape onto both.
        $sciTransactions = SciTransaction::with('eftTerminal')
            ->whereNull('event_id')
            ->where('donation_type', 'ticket_order')
            ->orderByDesc('created_at')
            ->limit(200)
            ->get();
        $eftTransactions = $linklyTransactions->map(fn ($t) => (object) ['provider' => 'linkly', 'txn' => $t, 'created_at' => $t->created_at])
            ->concat($sciTransactions->map(fn ($t) => (object) ['provider' => 'cba_sci', 'txn' => $t, 'created_at' => $t->created_at]))
            ->sortByDesc('created_at')
            ->take(200)
            ->values();

        // "All Orders" (below) folds the EFT purchase/refund history in directly instead of
        // keeping a second, overlapping transactions table on the EFTPOS pane — see
        // EventConsoleController::show()'s identical pattern/reasoning.
        $linklyPurchaseByDonation = $linklyTransactions->where('txn_type', 'purchase')->keyBy('donation_id');
        $sciPurchaseByDonation = $sciTransactions->where('txn_type', 'purchase')->keyBy('donation_id');
        $eftOrphanRows = $eftTransactions->filter(fn ($row) => $row->txn->txn_type === 'refund' || !$row->txn->donation_id)->values();

        $ticketControllers = DB::table('ticket_controllers')
            ->join('users', 'ticket_controllers.user_id', '=', 'users.id')
            ->select('users.id', 'users.name', 'users.email', 'users.status', 'users.last_login_at', 'users.last_reset_email_sent_at', 'ticket_controllers.level')
            ->orderBy('users.name')
            ->get();

        $allUsersForControllers = DB::table('users')->orderBy('name')->get(['id', 'name', 'email']);

        // Logs pane — same admin-tier gate as the console itself, mirroring
        // EventConsoleController's own event-admin-only Logs pane. Tickets has no event_id
        // to scope by (it's a standalone module), so every AuditLogService::log() call made
        // from ticket-related code paths is matched by its action text instead.
        $ticketLogs = collect();
        if ($canManageConsole) {
            $ticketLogs = DB::table('audit_logs')
                ->leftJoin('users', 'audit_logs.performed_by', '=', 'users.id')
                ->whereNull('audit_logs.event_id')
                ->whereRaw('LOWER(audit_logs.action) LIKE ?', ['%ticket%'])
                ->select('audit_logs.action', 'audit_logs.ip_address', 'audit_logs.created_at', 'users.name as performed_by_name')
                ->orderByDesc('audit_logs.created_at')
                ->limit(200)
                ->get();
        }

        // Settings pane — the ticket POS's own payment-method override, mirroring Event's
        // paymentMethodsOverride() concept: null means "inherit the global enabled_payment_
        // methods Setting" (same as before this pane existed), a saved array means "use only
        // these, regardless of what donations elsewhere are configured to accept".
        $ticketPaymentMethodsOverride = $this->ticketPaymentMethodsOverride();

        // Cash Banking pane — entry-level Ticket Controllers never reach this method at all
        // (redirected to the Ticket POS above), so in practice only admin-tier users ever
        // see this; canSettleCash/canViewCashHistory are still used (rather than
        // $canManageConsole directly) so the partial reads the same way it does on the POS
        // page, where the two really do differ.
        $canSettleCash = \App\Services\CashSettlementService::canSettle('tickets', null, $user, $activeRole);
        $canViewCashHistory = \App\Services\CashSettlementService::canViewHistory('tickets', null, $user, $activeRole);
        $cashPreview = null;
        $cashBankings = collect();
        $cashSettlements = collect();
        $currentTransactions = collect();
        $lastSettlementDate = null;
        if ($canSettleCash) {
            $cashPane = \App\Services\CashSettlementService::paneData('tickets', null, $canViewCashHistory);
            $cashPreview = $cashPane['cashPreview'];
            $cashBankings = $cashPane['cashBankings'];
            $cashSettlements = $cashPane['cashSettlements'];
            $currentTransactions = $cashPane['currentTransactions'];
            $lastSettlementDate = $cashPane['lastSettlementDate'];
        }
        $temple = Setting::templeBranding();
        $ticketBankAccount = Setting::effectiveTicketBankAccount();

        return view('admin.ticket-console', compact(
            'tickets',
            'canEdit',
            'canAdd',
            'canDelete',
            'canManageConsole',
            'cashPreview',
            'cashBankings',
            'cashSettlements',
            'currentTransactions',
            'lastSettlementDate',
            'canSettleCash',
            'canViewCashHistory',
            'temple',
            'ticketBankAccount',
            'activeRole',
            'orders',
            'totalSold',
            'todayTotal',
            'eftTerminals',
            'activeTerminals',
            'inactiveTerminals',
            'allOperational',
            'canManageRegistryLevel',
            'isSystemAdmin',
            'linklyMode',
            'cbaSciMode',
            'linklyTransactions',
            'sciTransactions',
            'eftTransactions',
            'linklyPurchaseByDonation',
            'sciPurchaseByDonation',
            'eftOrphanRows',
            'ticketControllers',
            'allUsersForControllers',
            'ticketLogs',
            'ticketPaymentMethodsOverride'
        ));
    }

    /**
     * @return array<int, string>|null null = inherit the global enabled_payment_methods
     *   Setting (the behaviour every ticket POS had before this override existed).
     */
    private function ticketPaymentMethodsOverride(): ?array
    {
        $raw = Setting::get('ticket_payment_methods_override', '');
        if ($raw === '' || $raw === null) {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? array_values($decoded) : null;
    }

    /**
     * Saves (or clears) the Ticket POS's own payment-method override — same admin tier as
     * the rest of the console's Settings-equivalent actions.
     */
    public function updateSettings(Request $request)
    {
        $user = Auth::user();
        $activeRole = $this->activeRole();
        if (!$this->canManageTicketConsole($user, $activeRole)) {
            abort(403, 'Unauthorized access.');
        }

        $validated = $request->validate([
            'use_global_payment_methods' => 'nullable|boolean',
            'payment_methods' => 'nullable|array',
            'payment_methods.*' => 'in:Cash,Bank Transfer',
        ]);

        if ($request->boolean('use_global_payment_methods')) {
            Setting::set('ticket_payment_methods_override', '');
        } else {
            Setting::set('ticket_payment_methods_override', json_encode(array_values($validated['payment_methods'] ?? [])));
        }

        AuditLogService::log('Updated Ticket POS settings (payment methods)');

        return redirect()->back()->with('success', 'Ticket settings updated.');
    }

    public function storeTicket(Request $request)
    {
        $user = Auth::user();
        $activeRole = $this->activeRole();
        if (!RolePermission::can($activeRole, 'tickets', 'add') && !$this->canManageTicketConsole($user, $activeRole)) {
            abort(403, 'Unauthorized access.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'category' => 'nullable|string|max:100',
            'price' => 'required|numeric|min:0.01',
            'status' => 'required|in:Active,Inactive',
            'sort_order' => 'nullable|integer|min:0',
            'background_color' => 'nullable|string|max:20',
            'image' => 'nullable|string|max:255',
        ]);

        Ticket::create($validated);
        AuditLogService::log("Created ticket type '{$validated['name']}' ({$validated['price']})");

        return redirect()->back()->with('success', 'Ticket type added.');
    }

    public function updateTicket(Request $request, $id)
    {
        $user = Auth::user();
        $activeRole = $this->activeRole();
        if (!RolePermission::can($activeRole, 'tickets', 'edit') && !$this->canManageTicketConsole($user, $activeRole)) {
            abort(403, 'Unauthorized access.');
        }

        $ticket = Ticket::findOrFail($id);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'category' => 'nullable|string|max:100',
            'price' => 'required|numeric|min:0.01',
            'status' => 'required|in:Active,Inactive',
            'sort_order' => 'nullable|integer|min:0',
            'background_color' => 'nullable|string|max:20',
            'image' => 'nullable|string|max:255',
        ]);

        $ticket->update($validated);
        AuditLogService::log("Updated ticket type '{$ticket->name}'");

        return redirect()->back()->with('success', 'Ticket type updated.');
    }

    /**
     * Whether the given user/active-role may open the POS page and sell tickets — the normal
     * RolePermission grid (Admin/Committee/etc.), or a Ticket Controller at 'entry' level or
     * above (never 'view' alone, which lands on the POS page per manageTickets()'s redirect but
     * can't actually transact — same read-only-vs-entry split as EventCoordinatorLevel).
     */
    private function canSellTickets($user, ?string $activeRole): bool
    {
        if (RolePermission::can($activeRole, 'tickets', 'add') || $this->canManageTicketConsole($user, $activeRole)) {
            return true;
        }

        return TicketControllerLevel::atLeast($this->controllerLevel($user, $activeRole), 'entry');
    }

    public function deleteTicket($id)
    {
        $user = Auth::user();
        $activeRole = $this->activeRole();
        if (!RolePermission::can($activeRole, 'tickets', 'delete') && !$this->canManageTicketConsole($user, $activeRole)) {
            abort(403, 'Unauthorized access.');
        }

        $ticket = Ticket::findOrFail($id);
        // Never actually deleted once it has sales history (TicketOrderItem keeps its own
        // name/price snapshot regardless, but the catalog entry itself should stay
        // referenceable) — deactivating is the safe default; only remove a never-sold entry.
        if (TicketOrderItem::where('ticket_id', $id)->exists()) {
            $ticket->update(['status' => 'Inactive']);
            return redirect()->back()->with('success', 'Ticket type has past sales, so it was deactivated instead of deleted.');
        }

        $ticket->delete();
        AuditLogService::log("Deleted ticket type '{$ticket->name}'");

        return redirect()->back()->with('success', 'Ticket type deleted.');
    }

    /**
     * The dedicated POS page — a cart-style "add tickets, adjust quantities, take payment"
     * screen, separate from the donation POS page per this being its own standalone module.
     */
    public function posShow(\Illuminate\Http\Request $request)
    {
        $user = Auth::user();
        $activeRole = $this->activeRole();
        $controllerLevel = $this->controllerLevel($user, $activeRole);
        // A view-level Ticket Controller still lands here (see manageTickets()'s redirect)
        // even though they can't complete a sale — the "Complete Sale" action itself is
        // gated by canSellTickets() separately, same read-only-landing pattern the console
        // uses for a view-level coordinator on the donations table.
        if (!$this->canSellTickets($user, $activeRole) && $controllerLevel === null) {
            abort(403, 'Unauthorized access.');
        }

        $tickets = Ticket::active()->orderBy('sort_order')->orderBy('name')->get();
        // The Ticket Console's own Settings pane can override which of Cash/Bank
        // Transfer the POS page offers, independent of the global enabled_payment_methods
        // Setting donations elsewhere use — null means "inherit that global list" (the
        // POS page's original behaviour, unchanged).
        $override = $this->ticketPaymentMethodsOverride();
        $basePaymentMethods = \App\Services\PaymentMethods::within($override);
        // EFT Terminal is offered on the ticket POS page whenever it's paired, the same way the
        // donation POS page offers it — not gated behind the global enabled_payment_methods
        // list (which predates EFT Terminal and is about the *manual* Log Donation forms).
        // Card stays on offer unless Settings › Payment methods has switched it off.
        $cardOn = !\App\Services\PaymentMethods::configured() || \App\Services\PaymentMethods::isEnabled('EFT Terminal');
        $paymentMethods = array_values(array_unique(array_merge(
            array_intersect($basePaymentMethods, ['Cash', 'Bank Transfer']),
            $cardOn ? ['EFT Terminal'] : []
        )));
        $temple = \App\Models\Setting::templeBranding();

        // Power Fail recovery (same mechanism as PosDonationController::show()): any
        // non-terminal Purchase whose ledger meta marks it as a ticket order, recent enough
        // to still plausibly be sitting on the terminal. Ticket orders never carry an
        // event_id (the module isn't tied to events), so this is scoped by record_type
        // instead of event_id.
        $pendingEftRecovery = \App\Models\LinklyTransaction::where('txn_type', 'purchase')
            ->whereNotIn('status', \App\Models\LinklyTransaction::TERMINAL_STATUSES)
            ->where('created_at', '>=', now()->subMinutes(30))
            ->get()
            ->first(fn ($txn) => ($txn->meta['record_type'] ?? null) === 'ticket_order');

        $canSell = $this->canSellTickets($user, $activeRole);
        $canManageConsole = $this->canManageTicketConsole($user, $activeRole, $controllerLevel);

        // Every currently PAIRED terminal — the operator picks which one they're using (saved
        // both to this browser and against their own account, see ticket-pos.blade.php's
        // terminal picker and EftTerminalController::selectForMe()), so two computers can each
        // run their own ticket counter on two different terminals at once. An
        // unpaired terminal can't take a payment at all, so it's left off this list entirely
        // rather than offered as a selectable-but-broken option (it still shows on the EFT
        // Terminal Settings page, grouped under "Inactive").
        $linklyMode = \App\Services\LinklyConfigService::mode();
        // Register-aware: a paired register's own configured terminal for Ticket Sales
        // wins first (a station's hardware fact, see EftTerminal::defaultForContext()),
        // falling back to the per-operator default (EftTerminal::default()) otherwise.
        $register = $request->attributes->get('register');
        $myDefaultTerminalId = EftTerminal::defaultForContext($register, 'tickets', null)?->id;
        $eftTerminalsForJs = EftTerminal::orderByDesc('is_default')->orderBy('label')->get()
            ->filter(fn ($t) => $t->isPairedFor($linklyMode))
            ->map(function ($t) use ($linklyMode, $myDefaultTerminalId) {
                $status = $t->lastKnownStatus();
                return [
                    'id' => $t->id,
                    'label' => $t->label,
                    'provider' => $t->provider,
                    'is_default' => $t->id === $myDefaultTerminalId,
                    'paired' => $t->isPairedFor($linklyMode),
                    'status' => $status['state'],
                    'status_at' => $status['at']?->diffForHumans(),
                ];
            })
            ->values();

        // The "Manage PIN" topbar icon only makes sense for an account the POS PIN feature
        // actually applies to — showing it to everyone else would just be a dead-end 403.
        $canManagePosPin = (bool) app(AuthController::class)->possiblePosDestinations($user);

        // Pooja booking tiles live in the same item grid as tickets (Pooja Bookings plan
        // Phase E) — same grid check the Pooja Portal's own "Create Booking" button
        // (Phase D) already uses, not a fixed role list, so whoever an admin grants
        // 'bookings'->'add' to sees them here too. The 'Custom' anchor row is excluded —
        // it gets its own pinned tile, not a $0 catalog entry.
        $canCreateBookings = \App\Models\RolePermission::can($activeRole, 'bookings', 'add');
        $bookingPoojas = $canCreateBookings
            ? \Illuminate\Support\Facades\DB::table('poojas')->where('status', 'Active')->where('category', '!=', 'Custom')->orderBy('pooja_name')->get()
            : collect();
        $bookingPriests = $canCreateBookings
            ? \Illuminate\Support\Facades\DB::table('priests')
                ->join('users', 'priests.user_id', '=', 'users.id')
                ->whereIn('priests.employment_status', ['Active', 'On Leave'])
                ->select('priests.*', 'users.name')
                ->get()
            : collect();

        // The Poojas menu's default "Recent" tab — whichever pooja types were booked most
        // recently (across every entry point, not just this page), so the counter's most
        // commonly re-booked items are the first thing they see rather than hunting through
        // categories. Distinct on pooja_id (MAX(created_at) per pooja), newest first,
        // capped at 8 — a quick-pick list, not a full history.
        $recentPoojaIds = $canCreateBookings
            ? \Illuminate\Support\Facades\DB::table('pooja_bookings')
                ->join('poojas', 'pooja_bookings.pooja_id', '=', 'poojas.pooja_id')
                ->where('poojas.status', 'Active')
                ->where('poojas.category', '!=', 'Custom')
                ->selectRaw('pooja_bookings.pooja_id, MAX(pooja_bookings.created_at) as last_booked')
                ->groupBy('pooja_bookings.pooja_id')
                ->orderByDesc('last_booked')
                ->limit(8)
                ->pluck('pooja_bookings.pooja_id')
                ->all()
            : [];

        // Settle Till widget — entry-level Ticket Controllers only ever reach this page
        // (never the full console, see manageTickets()'s redirect), so this is their only
        // way to settle the till; tickets has no separate pos tier, so entry gets full
        // history here too (see CashSettlementService::canSettle()/canViewHistory()).
        $canSettleCash = \App\Services\CashSettlementService::canSettle('tickets', null, $user, $activeRole);
        $canViewCashHistory = \App\Services\CashSettlementService::canViewHistory('tickets', null, $user, $activeRole);
        $cashPreview = null;
        $cashBankings = collect();
        $cashSettlements = collect();
        $currentTransactions = collect();
        $lastSettlementDate = null;
        if ($canSettleCash) {
            $cashPane = \App\Services\CashSettlementService::paneData('tickets', null, $canViewCashHistory);
            $cashPreview = $cashPane['cashPreview'];
            $cashBankings = $cashPane['cashBankings'];
            $cashSettlements = $cashPane['cashSettlements'];
            $currentTransactions = $cashPane['currentTransactions'];
            $lastSettlementDate = $cashPane['lastSettlementDate'];
        }

        return view('admin.ticket-pos', compact(
            'tickets', 'paymentMethods', 'temple', 'pendingEftRecovery', 'canSell', 'canManageConsole', 'eftTerminalsForJs', 'canManagePosPin',
            'canSettleCash', 'canViewCashHistory', 'cashPreview', 'cashBankings', 'cashSettlements', 'currentTransactions', 'lastSettlementDate',
            'canCreateBookings', 'bookingPoojas', 'bookingPriests', 'recentPoojaIds'
        ));
    }

    /**
     * Records a ticket order for a synchronous payment method (Cash/Bank Transfer) —
     * the EFT Terminal path instead goes through DonationController::startEftCharge()/
     * pollEftCharge(), which calls createOrderFromCart() below once Linkly confirms approval.
     */
    public function storeOrder(Request $request)
    {
        $user = Auth::user();
        $activeRole = $this->activeRole();
        if (!$this->canSellTickets($user, $activeRole)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $validated = $request->validate([
            'customer_name' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile' => 'nullable|string|max:20',
            'cart_json' => 'required|string',
            'payment_method' => ['required', 'string', \App\Services\PaymentMethods::rule(['Cash', 'Bank Transfer'])],
        ]);

        $cart = $this->decodeCart($validated['cart_json']);
        if (empty($cart)) {
            return response()->json(['success' => false, 'message' => 'The order is empty.'], 422);
        }

        $orderId = $this->createOrderFromCart(
            $cart,
            $validated['customer_name'] ?? null,
            $validated['email'] ?? null,
            $validated['mobile'] ?? null,
            $validated['payment_method'],
            'Paid',
            'TKTORD-' . strtoupper(uniqid())
        );

        return response()->json(['success' => true, 'message' => 'Order recorded.', 'order_id' => $orderId, 'print_url' => route('admin.tickets.print', $orderId)]);
    }

    /**
     * Shared by storeOrder() (Cash/Bank, called directly) and
     * DonationController::createDonationIfApprovedPurchaseUnrecorded() (EFT Terminal, called
     * once Linkly confirms approval) — the one place a TicketOrder + its TicketOrderItems +
     * TicketStubs are actually created, so both payment paths can never drift into building
     * an order differently.
     *
     * @param array<int, array{ticket_id: ?int, name: string, price: float, quantity: int}> $cart
     */
    public function createOrderFromCart(
        array $cart,
        ?string $customerName,
        ?string $email,
        ?string $mobile,
        string $paymentMethod,
        string $paymentStatus,
        ?string $transactionId,
        ?string $sourceChannel = null
    ): int {
        $total = 0;
        foreach ($cart as $line) {
            $total += (float) $line['price'] * (int) $line['quantity'];
        }

        $order = TicketOrder::create([
            'customer_name' => $customerName,
            'email' => $email,
            'mobile' => $mobile,
            'total_amount' => round($total, 2),
            'payment_method' => $paymentMethod,
            'payment_status' => $paymentStatus,
            'source_channel' => $sourceChannel ?? \App\Services\TransactionChannel::resolve(),
            'transaction_id' => $transactionId,
            'order_date' => now()->toDateString(),
            'sold_by' => Auth::id(),
        ]);

        foreach ($cart as $line) {
            $quantity = (int) $line['quantity'];
            if ($quantity < 1) {
                continue;
            }
            $item = TicketOrderItem::create([
                'ticket_order_id' => $order->id,
                'ticket_id' => $line['ticket_id'] ?? null,
                'ticket_name' => $line['name'],
                'unit_price' => $line['price'],
                'quantity' => $quantity,
                'line_total' => round((float) $line['price'] * $quantity, 2),
            ]);
            TicketStub::createForItem($item, $quantity);
        }

        AuditLogService::log("Sold ticket order #{$order->id} for {$order->total_amount} ({$paymentMethod})");

        return $order->id;
    }

    /**
     * Called by DonationController's EFT auto-create fallback (see
     * createDonationIfApprovedPurchaseUnrecorded()) once a ticket-order Purchase is confirmed
     * approved — the cart was captured in the ledger row's meta at startEftCharge() time,
     * the same way donor details are for a donation.
     */
    public function createOrderFromLedgerMeta(array $meta, string $transactionId, ?string $sourceChannel = null): ?int
    {
        $cart = $meta['cart'] ?? [];
        if (empty($cart)) {
            return null;
        }

        return $this->createOrderFromCart(
            $cart,
            $meta['customer_name'] ?? null,
            $meta['email'] ?? null,
            $meta['mobile'] ?? null,
            'EFT Terminal',
            'Paid',
            $transactionId,
            $sourceChannel
        );
    }

    /**
     * @return array<int, array{ticket_id: ?int, name: string, price: float, quantity: int}>
     */
    private function decodeCart(string $cartJson): array
    {
        $cart = json_decode($cartJson, true);
        if (!is_array($cart)) {
            return [];
        }

        return array_values(array_filter(array_map(function ($line) {
            if (empty($line['name']) || !isset($line['price']) || !isset($line['quantity']) || (int) $line['quantity'] < 1) {
                return null;
            }
            return [
                'ticket_id' => isset($line['ticket_id']) ? (int) $line['ticket_id'] : null,
                'name' => (string) $line['name'],
                'price' => (float) $line['price'],
                'quantity' => (int) $line['quantity'],
            ];
        }, $cart)));
    }

    /**
     * Ticket Sales now lives as a pane inside the Ticket Console — this route is kept only
     * so an old bookmark/link still lands somewhere sensible.
     */
    public function manageOrders(Request $request)
    {
        return redirect()->route('admin.tickets.index');
    }

    /**
     * A print-ready page listing every stub for one order — one stub per physical ticket
     * (quantity 5 of a $5 ticket produces 5 separately-printable stubs here), so the browser's
     * own print dialog can send them straight to a receipt/label printer.
     */
    public function printOrder($orderId)
    {
        $user = Auth::user();
        $activeRole = $this->activeRole();
        if (!RolePermission::can($activeRole, 'tickets', 'view') && !$this->canSellTickets($user, $activeRole)) {
            abort(403, 'Unauthorized access.');
        }

        $order = TicketOrder::with(['items.stubs'])->findOrFail($orderId);
        $temple = \App\Models\Setting::templeBranding();

        DB::table('ticket_stubs')
            ->whereIn('id', $order->items->flatMap->stubs->pluck('id'))
            ->whereNull('printed_at')
            ->update(['printed_at' => now()]);

        return view('admin.ticket-print', compact('order', 'temple'));
    }

    /**
     * Builds every un-printed stub's print data and, where possible, prints it straight to
     * the configured network thermal printer server-side. Same permission gate and "mark
     * printed on request" behaviour as printOrder() above (the existing browser-print view
     * this is an alternative to), just triggered via AJAX from ticket-pos.blade.php instead
     * of opening a new tab.
     *
     * The server-side print (via ThermalPrinterSettings/EscPosPrinterService) only succeeds
     * when THIS backend happens to be on the same local network as the printer — true for a
     * local XAMPP install used for testing, never true once deployed to remote hosting
     * (test.hasq.org/hasq.org), since a temple's receipt printer lives on the temple's own
     * private LAN, unreachable from outside it. That's why this always also returns the raw
     * stub data: the frontend's real fallback is public/js/print-agent.js, a small program
     * running on the POS computer itself (same local network as the printer), not this
     * backend — see that file's own docblock for the full explanation. Always 200, never an
     * HTTP error, so the frontend can always fall back further (agent, then printOrder()'s
     * browser view).
     */
    public function autoPrintOrder(Request $request, $orderId)
    {
        $user = Auth::user();
        $activeRole = $this->activeRole();
        if (!RolePermission::can($activeRole, 'tickets', 'view') && !$this->canSellTickets($user, $activeRole)) {
            abort(403, 'Unauthorized access.');
        }

        $order = TicketOrder::with(['items.stubs'])->findOrFail($orderId);
        $temple = Setting::templeBranding();

        $stubs = [];
        foreach ($order->items as $item) {
            foreach ($item->stubs as $stub) {
                $stubs[] = [
                    'temple_name' => $temple['name'] ?? 'Temple',
                    'temple_subtitle' => $temple['subtitle'] ?? null,
                    'ticket_name' => $item->ticket_name,
                    'price_text' => trim(($temple['currency'] ?? '') . ' ' . number_format($item->unit_price, 2)),
                    'order_meta' => 'Order #' . str_pad($order->id, 5, '0', STR_PAD_LEFT) . ' - ' . $order->order_date->format('d M Y'),
                    'customer_name' => $order->customer_name,
                    'stub_number' => $stub->stub_number,
                ];
            }
        }

        DB::table('ticket_stubs')
            ->whereIn('id', $order->items->flatMap->stubs->pluck('id'))
            ->whereNull('printed_at')
            ->update(['printed_at' => now()]);

        if (\App\Services\ThermalPrinterSettings::isConfigured()) {
            try {
                $printer = new \App\Services\EscPosPrinterService();
                foreach ($stubs as $stub) {
                    $printer->printTicketStub($stub);
                }
                return response()->json(['success' => true]);
            } catch (\Exception $e) {
                // Fall through — hand the stub data to the frontend's local Print Agent instead.
            }
        }

        return response()->json(['success' => false, 'stubs' => $stubs]);
    }

    /**
     * ---------- EFTPOS console actions ----------
     * These mirror DonationController's refund/logon/reprint/pair actions but for the
     * shared terminal's ticket-related transactions specifically (event_id always null).
     * Gated the same "admin tier" way as DonationController::canManageEftForEvent() — Admin/
     * Committee-equivalent via the 'tickets' edit grant, or a Ticket Controller at 'admin'
     * level.
     */
    private function eftNotificationUri(): string
    {
        return url('/admin/eft/webhook/{{type}}');
    }

    public function pairEft(Request $request)
    {
        $user = Auth::user();
        $activeRole = $this->activeRole();
        if (!$this->canManageTicketConsole($user, $activeRole)) {
            abort(403, 'Unauthorized access.');
        }

        $validated = $request->validate([
            'pair_code' => 'required|string|max:10',
            'terminal_id' => 'required|integer|exists:eft_terminals,id',
        ]);
        $terminal = EftTerminal::find($validated['terminal_id']);

        $result = LinklyEftService::pair($validated['pair_code'], $terminal);
        AuditLogService::log('EFT terminal pairing ' . ($result['success'] ? 'succeeded' : 'failed') . " (from ticket console, terminal: {$terminal->label})");

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function logonEft(Request $request)
    {
        $user = Auth::user();
        $activeRole = $this->activeRole();
        if (!$this->canManageTicketConsole($user, $activeRole)) {
            abort(403, 'Unauthorized access.');
        }

        $validated = $request->validate(['terminal_id' => 'nullable|integer|exists:eft_terminals,id']);
        $terminal = EftTerminal::resolveOrDefault($validated['terminal_id'] ?? null);
        if (!$terminal) {
            return redirect()->back()->with('error', 'No EFT terminal is configured yet.');
        }

        $result = LinklyEftService::logon($terminal);

        LinklyTransaction::create([
            'pos_txn_ref' => 'LGN' . now()->format('mdHis') . rand(100, 999),
            'txn_type' => 'logon',
            'eft_terminal_id' => $terminal->id,
            'status' => $result['success'] ? 'approved' : 'failed',
            'response_text' => $result['message'],
            'initiated_by' => $user->id,
            'authorised_by' => $user->id,
        ]);

        AuditLogService::log('Linkly terminal Logon (' . $terminal->label . '): ' . $result['message']);

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function reprintEftReceipt(Request $request, string $sessionId)
    {
        $user = Auth::user();
        $activeRole = $this->activeRole();
        if (!$this->canManageTicketConsole($user, $activeRole)) {
            abort(403, 'Unauthorized access.');
        }

        $terminal = LinklyTransaction::where('linkly_session_id', $sessionId)->first()?->eftTerminal ?? EftTerminal::default();
        if (!$terminal) {
            return redirect()->back()->with('error', 'No EFT terminal is configured yet.');
        }

        $result = LinklyEftService::reprintReceipt($sessionId, $terminal);
        AuditLogService::log('Linkly receipt reprint requested for session ' . $sessionId . ': ' . $result['message']);

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function refundEftCharge(Request $request, int $transactionId)
    {
        $user = Auth::user();
        $activeRole = $this->activeRole();
        if (!$this->canManageTicketConsole($user, $activeRole)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $original = LinklyTransaction::find($transactionId);
        if (!$original || $original->txn_type !== 'purchase') {
            return response()->json(['success' => false, 'message' => 'Original transaction not found.'], 404);
        }

        if ($original->status !== 'approved') {
            return response()->json(['success' => false, 'message' => 'Only an approved purchase can be refunded.'], 422);
        }

        $alreadyRefunded = LinklyTransaction::where('original_transaction_id', $original->id)
            ->whereIn('status', ['initiated', 'in_progress', 'approved'])
            ->exists();
        if ($alreadyRefunded) {
            return response()->json(['success' => false, 'message' => 'This transaction has already been refunded, or a refund is already in progress.'], 422);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01|max:' . (float) $original->amount,
            'client_ref' => 'required|string|max:64',
        ]);

        $refundTxnRef = 'RFD' . now()->format('mdHis') . rand(100, 999);

        // A refund must return through the SAME terminal that took the original payment.
        $terminal = $original->eftTerminal ?? EftTerminal::default();
        if (!$terminal) {
            return response()->json(['success' => false, 'message' => 'No EFT terminal is configured yet.'], 422);
        }

        $result = LinklyEftService::startRefund(
            $terminal,
            (float) $validated['amount'],
            $refundTxnRef,
            $original->pos_txn_ref,
            $original->currency_code ?? Setting::get('currency_code', 'AUD'),
            $this->eftNotificationUri(),
            $user->id,
            $user->name
        );

        if ($result['success']) {
            LinklyTransaction::create([
                'pos_txn_ref' => $refundTxnRef,
                'client_ref' => $validated['client_ref'],
                'linkly_session_id' => $result['session_id'],
                'txn_type' => 'refund',
                'eft_terminal_id' => $terminal->id,
                'donation_type' => $original->donation_type,
                'donation_id' => $original->donation_id,
                'amount' => $validated['amount'],
                'currency_code' => $original->currency_code,
                'status' => 'initiated',
                'source_channel' => \App\Services\TransactionChannel::resolve(),
                'original_transaction_id' => $original->id,
                'initiated_by' => $user->id,
                'authorised_by' => $user->id,
            ]);
        }

        return response()->json($result, $result['success'] ? 200 : 422);
    }
}
