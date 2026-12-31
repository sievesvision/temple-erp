<?php

namespace App\Http\Controllers;

use App\Models\EftTerminal;
use App\Models\RolePermission;
use App\Models\SciTransaction;
use App\Models\Setting;
use App\Services\AuditLogService;
use App\Services\CbaSciService;
use App\Services\EftTerminalAccess;
use App\Services\EventCoordinatorLevel;
use App\Services\TicketControllerLevel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pairing actions for CBA Smart Terminal (mx51 Simple Cloud Integration) terminals —
 * mirrors EftTerminalController's own access gate exactly (same "who can manage the
 * registry" question, provider-agnostic). Every action redirects back to wherever the
 * form was actually submitted from (plain redirect()->back(), same as LinklyController::
 * pair() and EftTerminalController's own setDefault()/checkConnection()/destroy()) — this
 * pairing block is @include'd verbatim wherever the terminal registry appears (the
 * standalone EFT Terminal Settings page, both consoles, and Admin Settings), so there's no
 * fixed "home" route to send the browser back to.
 */
class CbaSciController extends Controller
{
    private function canManageRegistry(): bool
    {
        $user = Auth::user();
        $activeRole = $user ? session('active_role', $user->role) : null;
        return EftTerminalAccess::canManageRegistry($user, $activeRole);
    }

    /**
     * Same admin-tier gate as DonationController::canManageEftForEvent()/TicketController::
     * canManageTicketConsole() — Core Payments requires refunds be protected from
     * unauthorised use, never available at pos-entry/general-entry level even though those
     * levels CAN start a purchase (see DonationController::canUseEftTerminal()). Unified into
     * one helper (rather than split event/ticket methods like the two Linkly controllers)
     * since a single CbaSciController::refund() endpoint serves both contexts: $eventId
     * present means "this was an event donation, check Event Coordinator admin-level";
     * null means "this was a ticket sale, check Ticket Controller admin-level" instead.
     */
    private function canManageRefund($user, ?string $activeRole, $eventId): bool
    {
        if (!$user) {
            return false;
        }

        if ($activeRole === 'Admin' || RolePermission::can($activeRole, 'events', 'edit') || RolePermission::can($activeRole, 'tickets', 'edit')) {
            return true;
        }

        if ($eventId && $activeRole === 'Event Coordinator') {
            return EventCoordinatorLevel::atLeast(EventCoordinatorLevel::of((int) $eventId, $user->id), 'admin');
        }

        if (!$eventId && $activeRole === 'Ticket Controller') {
            return TicketControllerLevel::atLeast(TicketControllerLevel::of($user->id), 'admin');
        }

        return false;
    }

    public function pair(Request $request)
    {
        if (!$this->canManageRegistry()) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        $validated = $request->validate([
            'terminal_id' => 'required|exists:eft_terminals,id',
            'pairing_code' => 'required|string|max:20',
            'pairing_nickname' => 'nullable|string|max:255',
        ]);

        $terminal = EftTerminal::findOrFail($validated['terminal_id']);
        $result = CbaSciService::pair($validated['pairing_code'], $validated['pairing_nickname'] ?? null, $terminal);

        if ($result['success']) {
            AuditLogService::log("Paired mx51 Cloud terminal '{$terminal->label}' ({$terminal->key})");
        }

        // The re-pair widget on an already-registered terminal's own card (see
        // cba-sci-pairing.blade.php) calls this over fetch() so it can show the same
        // interactive confirmation-code step the Add Terminal wizard has, instead of landing
        // straight on the static "Paired successfully" view — CbaSciService::pair() itself is
        // unchanged, only the response format branches.
        if ($request->wantsJson()) {
            return response()->json(array_merge($result, [
                'terminal_id' => $terminal->id,
                'confirmation_code' => $terminal->sci_confirmation_code,
            ]));
        }

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message'])->with('expandTerminalId', $terminal->id);
    }

    public function testPairing(Request $request)
    {
        if (!$this->canManageRegistry()) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        $validated = $request->validate(['terminal_id' => 'required|exists:eft_terminals,id']);
        $terminal = EftTerminal::findOrFail($validated['terminal_id']);
        $result = CbaSciService::testPairing($terminal);

        // Deliberately does NOT auto-unpair on `still_paired === false` here, unlike
        // refreshPairingStatus() — mx51 returns the exact same no_active_pairings_found
        // response both for a pairing that's genuinely gone AND for one that's still waiting
        // on the admin to confirm the code on the physical terminal (no separate error code
        // exists to tell the two apart). Since Test is a manually-pressed, human-present
        // action — often pressed deliberately seconds after pairing, before the terminal has
        // even been touched — auto-unpairing here could destroy a pairing that's still mid
        // confirmation. The passive self-heal (refreshPairingStatus(), run on page load and
        // before a transaction, per SCIPAIRING10/SCIMULTI03) still clears a genuinely dead
        // pairing on its own; this button is purely informational.

        // The new Add Terminal wizard's confirmation screen calls this same endpoint over
        // fetch() rather than a form POST — the underlying CbaSciService::testPairing() call
        // above is unchanged either way, only the response format branches.
        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message'])->with('expandTerminalId', $terminal->id);
    }

    /**
     * Shared by two buttons on the pairing UI: the real "Unpair" action on an already-paired
     * terminal, and "Cancel" on the pairing form itself (see mx51's own certification
     * checklist, SCIPAIRING07 — cancelling must call this same Unpair endpoint and leave no
     * incomplete pairing record behind). Both end up here because CbaSciService::unpair()
     * already handles "nothing to unpair" gracefully; the only difference is the flash
     * message and whether it's audit-logged, decided by whether there was really a live
     * pairing to remove.
     */
    public function unpair(Request $request)
    {
        if (!$this->canManageRegistry()) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        $validated = $request->validate(['terminal_id' => 'required|exists:eft_terminals,id']);
        $terminal = EftTerminal::findOrFail($validated['terminal_id']);
        $wasPaired = $terminal->isSciPaired();
        $result = CbaSciService::unpair($terminal);

        if ($result['success'] && $wasPaired) {
            AuditLogService::log("Unpaired mx51 Cloud terminal '{$terminal->label}' ({$terminal->key})");
        }

        $message = $result['success'] && !$wasPaired ? 'Pairing cancelled.' : $result['message'];

        // The re-pair widget's own Cancel button calls this over fetch() too (same mx51
        // certification requirement, SCIPAIRING07, as the Add Terminal wizard's Cancel).
        if ($request->wantsJson()) {
            return response()->json(['success' => $result['success'], 'message' => $message]);
        }

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $message)->with('expandTerminalId', $terminal->id);
    }

    /**
     * Starts a purchase — mirrors DonationController::startEftCharge()'s validation/
     * authorization/record_type shape closely so a future frontend can treat "which EFT
     * provider" as an implementation detail behind one consistent request/response contract.
     */
    /**
     * The POS terminal picker's own live check — mx51's certification checklist calls for a
     * GET /pairing-info both when the pairing screen is viewed (EftTerminalController::
     * index() already covers that for the admin registry page) AND just before a transaction
     * starts (startPurchase() above) — but the POS's OWN "which terminal is this station
     * using" picker is effectively a third such screen, and previously never checked at all:
     * its list was built once at page load from the cached sci_pairing_id flag, which only
     * ever changes when someone explicitly presses Unpair, so a pairing silently revoked on
     * mx51's own side (re-paired elsewhere, cancelled from the terminal, etc.) kept showing
     * "Paired" indefinitely. Every paired mx51 terminal gets refreshed (self-healing via
     * CbaSciService::refreshPairingStatus() exactly as the registry page does) before the
     * fresh paired/unpaired state for every terminal (not just mx51 ones) is returned, so the
     * picker can show the real picture and grey out anything not actually usable.
     */
    public function refreshPickerStatus(Request $request)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        if (!$user || !app(DonationController::class)->canUseEftTerminal($user, $activeRole, $request->input('event_id'))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $linklyMode = \App\Services\LinklyConfigService::mode();
        $terminals = EftTerminal::orderByDesc('is_default')->orderBy('label')->get();
        // Per-operator, not the registry's raw global flag — see EftTerminal::default(), which
        // this mirrors, so the picker pre-selects whichever terminal THIS user last picked.
        $myDefaultTerminalId = EftTerminal::default($user)?->id;

        foreach ($terminals as $terminal) {
            if ($terminal->provider === 'cba_sci' && $terminal->isSciPaired()) {
                CbaSciService::refreshPairingStatus($terminal);
            }
        }

        $result = $terminals->map(function ($t) use ($linklyMode, $myDefaultTerminalId) {
            $t->refresh();
            return [
                'id' => $t->id,
                'key' => $t->key,
                'label' => $t->label,
                'provider' => $t->provider,
                'is_default' => $t->id === $myDefaultTerminalId,
                'paired' => $t->isPairedFor($linklyMode),
                // Only meaningful for mx51 — the picker shows these as the terminal's
                // "mandatory fields" once paired, and the key for a once-paired terminal
                // (sci_tid especially) can still matter to display even if it's gone unpaired
                // since, so neither is gated behind the current paired state.
                'sci_pairing_id' => $t->provider === 'cba_sci' ? $t->sci_pairing_id : null,
                'sci_tid' => $t->provider === 'cba_sci' ? $t->sci_tid : null,
            ];
        })->values();

        return response()->json(['success' => true, 'terminals' => $result]);
    }

    public function startPurchase(Request $request)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        $recordTypeInput = $request->input('record_type', 'donation');
        $recordType = in_array($recordTypeInput, ['ticket_order', 'pooja_booking', 'event_ticket_order'], true) ? $recordTypeInput : 'donation';

        if ($recordType === 'event_ticket_order') {
            // Event tickets — see DonationController::startEftCharge()'s identical branch.
            $ticketEvent = \App\Models\Event::find($request->input('event_id'));
            if (!$ticketEvent || !\App\Services\EventTicketAccess::canSell($ticketEvent, $user, $activeRole)) {
                return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
            }
        } elseif ($recordType === 'pooja_booking') {
            // Same grid resource/action the Linkly path and BookingController::store() both
            // gate on, not canUseEftTerminal() (which is about donations/tickets).
            if (!$user || !(RolePermission::can($activeRole, 'bookings', 'add') || RolePermission::can($activeRole, 'bookings', 'edit'))) {
                return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
            }
        } elseif (!$user || !app(DonationController::class)->canUseEftTerminal($user, $activeRole, $request->input('event_id'))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $validated = $request->validate([
            // Admin-configurable (EFT Terminal Settings) rather than a hardcoded 1 — see
            // App\Services\EftTransactionLimits.
            'amount' => 'required|numeric|min:' . \App\Services\EftTransactionLimits::minimumAmount(),
            'client_ref' => 'required|string|max:64',
            'event_id' => 'nullable|exists:events,event_id',
            'donor_name' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile' => 'nullable|string|max:20',
            'purpose' => 'nullable|string|max:100',
            'purpose_details' => 'nullable|string|max:2000',
            // Partial Pledge Payments at creation — see DonationController::storeGuestDonation()'s
            // identical field. Donation-only; ticket/booking charges never set this.
            'pledge_amount' => 'nullable|numeric|min:1',
            'cart_json' => 'nullable|string',
            'terminal_id' => 'nullable|integer|exists:eft_terminals,id',
            // Set only when this charge is completing an existing Pending guest donation —
            // see createRecordIfApprovedAndUnrecorded()'s own branch on this, mirroring
            // DonationController::startEftCharge()'s identical Linkly-side field.
            'edit_donation_id' => 'nullable|integer|exists:donations_without_logins,id',
            // Pooja-booking fields only — same loose validation DonationController::
            // startEftCharge() uses for its own identical fields (the real validation lives
            // in BookingService::create() itself).
            'pooja_id' => 'nullable|exists:poojas,pooja_id',
            'custom_pooja' => 'nullable|boolean',
            'custom_pooja_label' => 'nullable|string|max:255',
            'custom_fee' => 'nullable|numeric|min:0',
            'booking_date' => 'nullable|date',
            'booking_time' => 'nullable|string',
            'priest_option' => 'nullable|in:auto,preferred',
            'preferred_priest_id' => 'nullable|exists:priests,priest_id',
            'devotee_name' => 'nullable|string|max:255',
            'devotee_mobile' => 'nullable|string|max:20',
            'devotee_email' => 'nullable|email|max:255',
            'participant_details' => 'nullable|string|max:2000',
            // Paying a booking that already exists — see DonationController::startEftCharge().
            'existing_booking_id' => 'nullable|integer|exists:pooja_bookings,booking_id',
        ]);

        if ($recordType === 'event_ticket_order') {
            try {
                $validated['amount'] = \App\Services\EventTicketCounter::quoteForCharge($ticketEvent, $validated['cart_json'] ?? '');
            } catch (\RuntimeException $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
        }

        if ($recordType === 'pooja_booking' && !empty($validated['existing_booking_id'])) {
            $existingBooking = \App\Models\Booking::find($validated['existing_booking_id']);
            if (!$existingBooking || $existingBooking->booking_status !== 'Confirmed' || $existingBooking->payment_status === 'Paid') {
                return response()->json(['success' => false, 'message' => 'This booking is not waiting for payment.'], 422);
            }
            $validated['amount'] = (float) $existingBooking->total_amount;
        }

        $terminal = EftTerminal::resolveOrDefault($validated['terminal_id'] ?? null);
        if (!$terminal || $terminal->provider !== 'cba_sci') {
            return response()->json(['success' => false, 'message' => 'No SCI terminal is configured for this station.'], 422);
        }
        // The other of the two moments mx51's certification checklist requires a live
        // pairing-info check (see EftTerminalController::index() for the other one) — never
        // start charging against a pairing that's already been revoked on mx51's own side.
        if ($terminal->isSciPaired()) {
            \App\Services\CbaSciService::refreshPairingStatus($terminal);
        }
        if (!$terminal->isSciPaired()) {
            // mx51's own certification checklist (SCITX01) requires exactly this text — not a
            // paraphrase, and never the terminal's own label (which could itself carry mx51's
            // name, as "mx51 Certification Terminal" did here, leaking it into a customer-
            // facing error).
            return response()->json(['success' => false, 'message' => 'No active pairings found'], 422);
        }

        // Resume-in-place: an existing non-final attempt for this exact client_ref (a
        // refresh, or Pay clicked twice before the first request returned) hands back the
        // same mx51 transaction instead of starting a second one — identical reasoning to
        // startEftCharge()'s own resume check.
        $existing = SciTransaction::where('client_ref', $validated['client_ref'])
            ->whereNotIn('status', SciTransaction::FINAL_STATUSES)
            ->latest('id')
            ->first();
        if ($existing && $existing->sci_transaction_id) {
            return response()->json([
                'success' => true, 'message' => 'Resuming existing transaction.', 'resumed' => true,
                'transaction_id' => $existing->sci_transaction_id, 'version' => $existing->sci_version,
                'status' => $existing->status, 'pos_instructions' => $existing->pos_instructions,
            ]);
        }

        $result = CbaSciService::createPurchase($terminal, (float) $validated['amount']);

        if ($result['success']) {
            if ($recordType === 'event_ticket_order') {
                $meta = \App\Services\EventTicketCounter::ledgerMeta($ticketEvent, $validated, $user->id);
            } elseif ($recordType === 'ticket_order') {
                $meta = [
                    'record_type' => 'ticket_order',
                    'cart' => json_decode($validated['cart_json'] ?? '[]', true) ?: [],
                    'customer_name' => $validated['donor_name'] ?? null,
                    'email' => $validated['email'] ?? null,
                    'mobile' => $validated['mobile'] ?? null,
                ];
            } elseif ($recordType === 'pooja_booking') {
                // Custom Pooja resolves to the permanent anchor catalog row here (not
                // trusted from the client) — same server-side resolution the Linkly path
                // (DonationController::startEftCharge()) and BookingController::store()
                // both already do.
                $isCustomBooking = (bool) ($validated['custom_pooja'] ?? false);
                $poojaId = $isCustomBooking ? (int) Setting::get('custom_pooja_id') : ($validated['pooja_id'] ?? null);

                $meta = [
                    'record_type' => 'pooja_booking',
                    'pooja_id' => $poojaId,
                    'custom_pooja_label' => $isCustomBooking ? ($validated['custom_pooja_label'] ?? null) : null,
                    'custom_fee' => $isCustomBooking ? ($validated['custom_fee'] ?? null) : null,
                    'booking_date' => $validated['booking_date'] ?? null,
                    'booking_time' => $validated['booking_time'] ?? null,
                    'priest_option' => $validated['priest_option'] ?? 'auto',
                    'preferred_priest_id' => $validated['preferred_priest_id'] ?? null,
                    'devotee_name' => $validated['devotee_name'] ?? null,
                    'devotee_mobile' => $validated['devotee_mobile'] ?? null,
                    'devotee_email' => $validated['devotee_email'] ?? null,
                    'participant_details' => $validated['participant_details'] ?? null,
                    'existing_booking_id' => $validated['existing_booking_id'] ?? null,
                    'created_by_role' => $activeRole,
                    'created_by_user_id' => $user->id,
                ];
            } else {
                $meta = [
                    'record_type' => 'donation',
                    'donor_name' => $validated['donor_name'] ?? null,
                    'email' => $validated['email'] ?? null,
                    'mobile' => $validated['mobile'] ?? null,
                    'purpose' => $validated['purpose'] ?? null,
                    'purpose_details' => $validated['purpose_details'] ?? null,
                    'edit_donation_id' => $validated['edit_donation_id'] ?? null,
                    'pledge_amount' => $validated['pledge_amount'] ?? null,
                ];
            }

            SciTransaction::create([
                'client_ref' => $validated['client_ref'],
                'sci_transaction_id' => $result['transaction_id'],
                'sci_version' => $result['version'],
                'event_id' => $recordType === 'event_ticket_order' ? null : ($validated['event_id'] ?? null),
                'eft_terminal_id' => $terminal->id,
                'txn_type' => 'purchase',
                'amount' => $validated['amount'],
                'status' => $result['status'],
                'source_channel' => \App\Services\TransactionChannel::resolve(),
                'pos_instructions' => $result['pos_instructions'],
                'message' => $result['message'],
                'initiated_by' => $user->id,
                'meta' => $meta,
            ]);
        }

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Resolves the terminal from the SciTransaction row itself, never the caller's current
     * selection — same defensive reasoning as DonationController::resolveTerminalForSession().
     */
    private function resolveSciTransaction(string $transactionId): ?SciTransaction
    {
        return SciTransaction::where('sci_transaction_id', $transactionId)->latest('id')->first();
    }

    public function poll(Request $request, string $transactionId)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        if (!$user || !app(DonationController::class)->canUseEftTerminal($user, $activeRole, $request->input('event_id'))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $txn = $this->resolveSciTransaction($transactionId);
        if (!$txn || !$txn->eftTerminal) {
            return response()->json(['success' => false, 'message' => 'Transaction not found.'], 404);
        }

        // Never re-query mx51 for a transaction already finalised locally (a normal poll
        // reaching FINALISED, or a manual override) — mirrors override()'s own "never let a
        // later call contradict an existing result" guard. Without this, a stray poll (a
        // request already in flight when the client stopped polling, another open tab, a
        // resumed session) could get back something like DEVICE_NOT_CONNECTED for a
        // transaction mx51 itself has already forgotten about, and silently un-finalise a
        // transaction that was correctly resolved — reopening exactly the stuck-popup/
        // resume-loop class of bug this is meant to prevent.
        if (in_array($txn->status, SciTransaction::FINAL_STATUSES, true)) {
            return response()->json([
                'done' => true,
                'success' => $txn->result_financial_status === 'APPROVED',
                'status' => $txn->status,
                'message' => $txn->message,
                'pos_instructions' => $txn->pos_instructions,
                'result_financial_status' => $txn->result_financial_status,
                'merchant_receipt' => $txn->merchant_receipt,
                'customer_receipt' => $txn->customer_receipt,
                'transient_error' => false,
                'donation_id' => $txn->donation_id,
            ]);
        }

        // mx51's own documented rule: min_version is always the last CONFIRMED version + 1
        // (never self-incremented from a previous request value) — sci_version stores the
        // actual last-known version, not a pre-computed min_version, so that +1 happens here
        // on every call rather than compounding across polls. The row's own last-seen
        // version is the only trustworthy basis for it — never the client's, which could be
        // stale (a second tab, a slow request) and would otherwise risk re-processing an
        // already-superseded response.
        $result = CbaSciService::pollTransaction($txn->eftTerminal, $transactionId, $txn->sci_version + 1);

        $txn->update(array_filter([
            'sci_version' => $result['version'],
            'status' => $result['status'] ?? $txn->status,
            'pos_instructions' => $result['pos_instructions'],
            'message' => $result['message'],
            'result_financial_status' => $result['result_financial_status'],
            'result_amounts' => $result['result_amounts'],
            'result_card_details' => $result['result_card_details'],
            'merchant_receipt' => $result['merchant_receipt'],
            'customer_receipt' => $result['customer_receipt'],
        ], fn ($v) => $v !== null));

        $fresh = $txn->fresh();
        if ($fresh->txn_type === 'refund') {
            $this->markDonationCancelledIfRefundJustApproved($fresh);
            $donationId = $fresh->donation_id;
        } else {
            $donationId = $this->createRecordIfApprovedAndUnrecorded($fresh);
        }

        return response()->json([
            'done' => $result['done'],
            'success' => $result['success'],
            'status' => $result['status'],
            'message' => $result['message'],
            'pos_instructions' => $result['pos_instructions'],
            'result_financial_status' => $result['result_financial_status'],
            'merchant_receipt' => $result['merchant_receipt'],
            'customer_receipt' => $result['customer_receipt'],
            'transient_error' => $result['transient_error'],
            'donation_id' => $donationId,
        ]);
    }

    /**
     * Requests mx51 cancel a transaction still in progress — see CbaSciService::
     * cancelTransaction()'s docblock for why this alone doesn't resolve the outcome; the
     * frontend keeps polling afterward exactly as it already does for any other transaction.
     */
    public function cancel(Request $request, string $transactionId)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        if (!$user || !app(DonationController::class)->canUseEftTerminal($user, $activeRole, $request->input('event_id'))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $txn = $this->resolveSciTransaction($transactionId);
        if (!$txn || !$txn->eftTerminal) {
            return response()->json(['success' => false, 'message' => 'Transaction not found.'], 404);
        }

        $result = CbaSciService::cancelTransaction($txn->eftTerminal, $transactionId);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Starts a refund for a completed mx51 purchase — mirrors DonationController::
     * refundEftCharge()/TicketController::refundEftCharge() (admin-only gate, duplicate-refund
     * protection, amount capped at the original), but unified across event/ticket contexts
     * since CbaSciService::createRefund() is provider-generic. Runs through the same async
     * start+poll+Action-Framework modal flow as a purchase (see startPurchase()/poll()), since
     * a refund is a real terminal transaction, not a database edit.
     *
     * The operator picks which paired mx51 terminal to run the refund through (mx51's own
     * reference POS allows this); it defaults to whichever terminal took the original payment
     * only when the caller doesn't specify one, it's never forced.
     */
    public function refund(Request $request, string $transactionId)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        $original = SciTransaction::where('sci_transaction_id', $transactionId)
            ->where('txn_type', 'purchase')
            ->latest('id')
            ->first();
        if (!$original) {
            return response()->json(['success' => false, 'message' => 'Original transaction not found.'], 404);
        }

        if (!$this->canManageRefund($user, $activeRole, $original->event_id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        if ($original->status !== 'FINALISED' || $original->result_financial_status !== 'APPROVED') {
            return response()->json(['success' => false, 'message' => 'Only an approved purchase can be refunded.'], 422);
        }

        // Duplicate-refund protection: block a second attempt while one is already in
        // flight (not yet FINALISED) or has already succeeded (FINALISED + APPROVED) for
        // this same purchase — mirrors the Linkly controllers' own
        // initiated/in_progress/approved check, translated to mx51's own status vocabulary.
        $alreadyRefunded = SciTransaction::where('original_transaction_id', $original->id)
            ->where(function ($q) {
                $q->whereNotIn('status', SciTransaction::FINAL_STATUSES)
                    ->orWhere('result_financial_status', 'APPROVED');
            })
            ->exists();
        if ($alreadyRefunded) {
            return response()->json(['success' => false, 'message' => 'This transaction has already been refunded, or a refund is already in progress.'], 422);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01|max:' . (float) $original->amount,
            'client_ref' => 'required|string|max:64',
            'terminal_id' => 'nullable|integer|exists:eft_terminals,id',
        ]);

        // Defaults to the terminal that took the original payment when the caller doesn't
        // pick one, but the operator can choose any other paired mx51 terminal instead.
        $terminal = isset($validated['terminal_id'])
            ? EftTerminal::find($validated['terminal_id'])
            : $original->eftTerminal;

        if (!$terminal || $terminal->provider !== 'cba_sci') {
            return response()->json(['success' => false, 'message' => 'Select a valid SCI terminal for this refund.'], 422);
        }
        // Same live pairing-info check startPurchase() runs — a refund is just as much
        // "initiating a transaction" per mx51's certification checklist, and relying on
        // stale local state here would let a revoked pairing silently attempt a refund.
        if ($terminal->isSciPaired()) {
            CbaSciService::refreshPairingStatus($terminal);
        }
        if (!$terminal->isSciPaired()) {
            return response()->json(['success' => false, 'message' => 'No active pairings found'], 422);
        }

        $result = CbaSciService::createRefund($terminal, (float) $validated['amount']);

        if ($result['success']) {
            SciTransaction::create([
                'client_ref' => $validated['client_ref'],
                'sci_transaction_id' => $result['transaction_id'],
                'sci_version' => $result['version'],
                'event_id' => $original->event_id,
                'eft_terminal_id' => $terminal->id,
                'donation_type' => $original->donation_type,
                'donation_id' => $original->donation_id,
                // Carried over so markDonationCancelledIfRefundJustApproved() can cancel
                // exactly the payment this refund is for, not the whole donation.
                'donation_payment_id' => $original->donation_payment_id,
                'original_transaction_id' => $original->id,
                'txn_type' => 'refund',
                'amount' => $validated['amount'],
                'status' => $result['status'],
                'source_channel' => \App\Services\TransactionChannel::resolve(),
                'pos_instructions' => $result['pos_instructions'],
                'message' => $result['message'],
                'initiated_by' => $user->id,
                'authorised_by' => $user->id,
            ]);
        }

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    public function submitAction(Request $request, string $transactionId)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        if (!$user || !app(DonationController::class)->canUseEftTerminal($user, $activeRole, $request->input('event_id'))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $validated = $request->validate([
            'submit_url' => 'required|string|url',
            'form_values' => 'nullable|array',
        ]);

        $txn = $this->resolveSciTransaction($transactionId);
        if (!$txn || !$txn->eftTerminal) {
            return response()->json(['success' => false, 'message' => 'Transaction not found.'], 404);
        }

        $result = CbaSciService::submitAction($txn->eftTerminal, $validated['submit_url'], $validated['form_values'] ?? []);

        // Keep the stored row in sync with whatever mx51 just returned, same as poll() does —
        // without this, the client's own follow-up poll() call would still send the OLD
        // min_version (one past the last-stored value), asking mx51 to repeat a version it
        // already delivered right here instead of moving forward.
        if ($result['success'] && ($result['pos_instructions'] !== null || $result['status'] !== null)) {
            $txn->update(array_filter([
                'sci_version' => $result['version'] ?? null,
                'status' => $result['status'] ?? null,
                'pos_instructions' => $result['pos_instructions'] ?? null,
            ], fn ($v) => $v !== null));
        }

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * The transaction-recovery "override" flow (mx51's own docs have no API endpoint for
     * this — it's explicitly a POS-local decision): when polling has failed or timed out for
     * too long, the merchant is asked "Was the transaction successful?" and answers on the
     * POS's behalf. "Yes" records the sale exactly as a normal approval would; "No" leaves it
     * genuinely unresolved (never a hard decline — the card may still have been charged) so a
     * later real answer from mx51, or a human reconciling the statement, isn't contradicted
     * by a confident-looking but manufactured DECLINED.
     */
    public function override(Request $request, string $transactionId)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        if (!$user || !app(DonationController::class)->canUseEftTerminal($user, $activeRole, $request->input('event_id'))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $validated = $request->validate(['outcome' => 'required|in:approved,unresolved']);

        $txn = $this->resolveSciTransaction($transactionId);
        if (!$txn) {
            return response()->json(['success' => false, 'message' => 'Transaction not found.'], 404);
        }

        if (in_array($txn->status, SciTransaction::FINAL_STATUSES, true)) {
            // A real answer arrived after all — never let a manual override contradict it.
            return response()->json([
                'success' => true, 'message' => 'A result was already received for this transaction.',
                'status' => $txn->status, 'result_financial_status' => $txn->result_financial_status,
                'donation_id' => $txn->donation_id,
            ]);
        }

        $txn->update([
            'status' => 'FINALISED',
            'result_financial_status' => $validated['outcome'] === 'approved' ? 'APPROVED' : 'UNKNOWN',
            'meta' => array_merge($txn->meta ?? [], [
                'override' => ['by' => $user->id, 'outcome' => $validated['outcome'], 'at' => now()->toIso8601String()],
            ]),
        ]);

        $fresh = $txn->fresh();
        if ($validated['outcome'] !== 'approved') {
            $donationId = null;
        } elseif ($fresh->txn_type === 'refund') {
            $this->markDonationCancelledIfRefundJustApproved($fresh);
            $donationId = $fresh->donation_id;
        } else {
            $donationId = $this->createRecordIfApprovedAndUnrecorded($fresh);
        }

        AuditLogService::log(
            "Manually overrode mx51 Cloud transaction {$transactionId} as {$validated['outcome']}",
            $user->id,
            $txn->event_id
        );

        return response()->json(['success' => true, 'message' => 'Recorded.', 'donation_id' => $donationId]);
    }

    /**
     * Marks the underlying donation/order row 'Cancelled' once a refund transaction is
     * confirmed approved — exact mirror of DonationController::
     * markDonationCancelledIfRefundJustApproved(). Called from poll() right after the row
     * is updated with mx51's latest result, so the temple's own totals stop counting it
     * without a separate step.
     *
     * Partial Pledge Payments: for a devotee/guest donation, this now cancels only the ONE
     * donation_payments row this refund is actually for (via donation_payment_id, carried
     * over from the original purchase in refund() above) rather than blanket-cancelling the
     * whole donation — a pledge paid in several installments must not lose its OTHER
     * installments just because one of them was refunded. Falls back to the old
     * whole-row update for ticket_order/pooja_booking (no ledger concept there) or the rare
     * case donation_payment_id is still null (a transaction from before this anchor existed).
     */
    private function markDonationCancelledIfRefundJustApproved(SciTransaction $txn): void
    {
        if ($txn->status !== 'FINALISED' || $txn->result_financial_status !== 'APPROVED') {
            return;
        }
        if (!$txn->donation_type || !$txn->donation_id) {
            return;
        }

        if (in_array($txn->donation_type, ['devotee', 'guest'], true) && $txn->donation_payment_id) {
            $payment = \App\Models\DonationPayment::find($txn->donation_payment_id);
            if ($payment) {
                \App\Services\DonationPaymentService::cancelPayment($payment, 'Refunded');
                return;
            }
        }

        if ($txn->donation_type === 'event_ticket_order') {
            \App\Services\EventTicketCounter::markRefundedFromTerminal((int) $txn->donation_id, (float) $txn->amount);
            return;
        }

        $table = match ($txn->donation_type) {
            'devotee' => 'donations',
            'ticket_order' => 'ticket_orders',
            default => 'donations_without_logins',
        };
        if (in_array($txn->donation_type, ['devotee', 'guest'], true)) {
            Log::warning("CbaSci refund approved for {$txn->donation_type}:{$txn->donation_id} with no donation_payment_id anchor — falling back to cancelling the whole donation row.");
        }
        DB::table($table)->where('id', $txn->donation_id)->update(['payment_status' => 'Cancelled', 'updated_at' => now()]);
    }

    /**
     * Server-side safety net mirroring DonationController::createDonationIfApprovedPurchase
     * Unrecorded() exactly — an approved transaction whose ledger row has no linked donation/
     * order yet (the browser never got the chance to record it) gets recorded here instead,
     * from the donor/cart details captured at startPurchase() time. Runs on every poll and
     * on a "Yes" override, not just once, so an approved charge is never left unrecorded.
     */
    private function createRecordIfApprovedAndUnrecorded(SciTransaction $txn): ?int
    {
        if ($txn->status !== 'FINALISED' || $txn->result_financial_status !== 'APPROVED') {
            return null;
        }
        if ($txn->donation_id) {
            return $txn->donation_id;
        }

        $meta = $txn->meta ?? [];
        $transactionRef = $txn->sci_transaction_id;

        if (($meta['record_type'] ?? 'donation') === 'event_ticket_order') {
            $orderId = \App\Services\EventTicketCounter::createFromLedgerMeta($meta, $transactionRef);
            if ($orderId) {
                $txn->update(['donation_type' => 'event_ticket_order', 'donation_id' => $orderId]);
            }
            return $orderId;
        }

        if (($meta['record_type'] ?? 'donation') === 'ticket_order') {
            if (empty($meta['cart'])) {
                return null;
            }
            $orderId = app(TicketController::class)->createOrderFromLedgerMeta($meta, $transactionRef);
            if ($orderId) {
                $txn->update(['donation_type' => 'ticket_order', 'donation_id' => $orderId]);
            }
            return $orderId;
        }

        if (($meta['record_type'] ?? 'donation') === 'pooja_booking') {
            $bookingId = app(BookingController::class)->createBookingFromLedgerMeta($meta, $transactionRef);
            if ($bookingId) {
                $txn->update(['donation_type' => 'pooja_booking', 'donation_id' => $bookingId]);
            }
            return $bookingId;
        }

        // Completing an existing Pending/Pledge/Partially Paid donation records this
        // charge as one installment against it (Partial Pledge Payments) instead of
        // overwriting the donation row outright — mirrors DonationController::
        // createDonationIfApprovedPurchaseUnrecorded()'s identical Linkly-side branch.
        // allowOverage: this money has already moved on the physical terminal by the time
        // this runs — refusing to record it over a stale outstanding balance would lose a
        // real payment, which is worse than allowing the overage.
        if (!empty($meta['edit_donation_id'])) {
            $editDonationId = (int) $meta['edit_donation_id'];
            $payment = \App\Services\DonationPaymentService::recordPayment('guest', $editDonationId, [
                'amount' => $txn->amount,
                'payment_method' => 'EFT Terminal',
                'payment_status' => 'Completed',
                'transaction_id' => $transactionRef,
                'sci_transaction_id' => $txn->id,
            ], true);
            // Reverse link (donation_payments -> sci_transactions already set above via
            // sci_transaction_id; this is the OTHER direction) — see Phase E's refund fix,
            // which needs this to cancel exactly this payment, not the whole donation.
            $txn->update(['donation_type' => 'guest', 'donation_id' => $editDonationId, 'donation_payment_id' => $payment->id]);
            // wasRecentlyCreated: this method already guards against re-processing the same
            // $txn via the "if ($txn->donation_id) return;" check above, but
            // recordPayment()'s own idempotency (matching transaction_id) is a second,
            // independent layer — only send the receipt if this call actually created the
            // payment, not if it returned an already-existing one.
            if ($payment->wasRecentlyCreated) {
                \App\Services\DonationReceiptService::sendForInstallment('guest', $payment);
            }

            return $editDonationId;
        }

        if (empty($meta['donor_name'])) {
            return null;
        }

        $donationId = app(DonationController::class)->insertGuestDonationRecord([
            'donor_name' => $meta['donor_name'],
            'event_id' => $txn->event_id,
            'email' => $meta['email'] ?? null,
            'mobile' => $meta['mobile'] ?? null,
            'amount' => $txn->amount,
            // 'Event Donation' is this app's one sentinel for "no specific donation option
            // chosen" — see DonationController::createDonationIfApprovedPurchaseUnrecorded()'s
            // identical fix for why every fallback needs to agree on it. ?? first (not just
            // ?:) — $meta['purpose'] not existing at all would otherwise raise an "Undefined
            // array key" warning, since ?: still evaluates the left-hand lookup itself.
            'purpose' => ($meta['purpose'] ?? '') ?: 'Event Donation',
            'purpose_details' => $meta['purpose_details'] ?? null,
            'payment_method' => 'EFT Terminal',
            'payment_status' => 'Paid',
            'transaction_id' => $transactionRef,
            'donation_date' => now()->toDateString(),
            'pledge_amount' => $meta['pledge_amount'] ?? null,
        ]);
        // Reverse link — see the edit_donation_id branch's identical note above. A brand
        // new donation has exactly one payment, created moments ago in this same request.
        $freshPayment = \App\Models\DonationPayment::where('donation_type', 'guest')->where('donation_id', $donationId)->latest('id')->first();
        $txn->update(['donation_type' => 'guest', 'donation_id' => $donationId, 'donation_payment_id' => $freshPayment?->id]);

        return $donationId;
    }
}
