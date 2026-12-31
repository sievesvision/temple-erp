<?php

namespace App\Http\Controllers;

use App\Models\EftTerminal;
use App\Models\EventTicketAttendee;
use App\Models\EventTicketOrder;
use App\Models\EventTicketPass;
use App\Models\EventTicketSetting;
use App\Models\Setting;
use App\Services\AuditLogService;
use App\Services\EventTicketAccess;
use App\Services\EventTicketCounter;
use App\Services\EventTicketService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/** Selling tickets at the counter, and checking people in at the door. */
class EventTicketCounterController extends Controller
{
    private function event($event, string $level = 'sell')
    {
        $event = EventTicketManageController::resolveEvent($event);
        $ok = $level === 'sell' ? EventTicketAccess::canSell($event, Auth::user()) : EventTicketAccess::canView($event, Auth::user());
        if (!$ok) {
            abort(403, 'Unauthorized access.');
        }

        return $event;
    }

    public function show(Request $request, $event)
    {
        $event = $this->event($event);
        $settings = EventTicketSetting::forEvent($event);
        if (!$settings->exists || !$settings->enabled) {
            return redirect()->route('admin.events.pos', $event->slug ?? $event->event_id)->with('error', 'Tickets are not switched on for this event.');
        }
        EventTicketService::expireHolds($event->event_id);
        $sessions = EventTicketService::sessions($event);
        $offers = [];
        foreach ($sessions->isEmpty() ? [null] : $sessions->all() as $session) {
            $offers[$session?->id ?? 0] = EventTicketService::offer($event, 'counter', $session)->map(fn ($o) => [
                'id' => $o['type']->id, 'name' => $o['type']->name, 'category' => $o['type']->category,
                'price' => $o['price'], 'seats' => $o['type']->seats(), 'remaining' => $o['remaining'],
                'color' => $o['type']->color, 'hidden' => (bool) $o['type']->hidden,
            ])->values();
        }
        $selling = EventTicketService::isSelling($event, 'counter', $settings);
        $temple = Setting::templeBranding();
        $methods = $settings->counterMethods();

        $linklyMode = \App\Services\LinklyConfigService::mode();
        $register = $request->attributes->get('register');
        $myDefaultTerminalId = EftTerminal::defaultForContext($register, 'event', $event->event_id)?->id;
        $eftTerminals = EftTerminal::orderByDesc('is_default')->orderBy('label')->get()
            ->filter(fn ($t) => $t->isPairedFor($linklyMode))
            ->map(fn ($t) => ['id' => $t->id, 'label' => $t->label, 'provider' => $t->provider, 'is_default' => $t->id === $myDefaultTerminalId, 'paired' => true])
            ->values();
        $canManage = EventTicketAccess::canManage($event, Auth::user());
        $canCoordinate = EventTicketAccess::canCoordinate($event, Auth::user());
        $recent = EventTicketOrder::where('event_id', $event->event_id)->whereIn('channel', ['counter'])
            ->where('sold_by', Auth::id())->with('items')->orderByDesc('id')->limit(15)->get();

        // Same counter menu as the donation POS: where this person can go from here.
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        $level = $activeRole === 'Event Coordinator' ? \App\Services\EventCoordinatorLevel::of((int) $event->event_id, $user->id) : null;
        $canReturnToConsole = !($activeRole === 'Event Coordinator' && $level === 'pos');
        $canUseDonationPos = app(PosDonationController::class)->canUsePos($user, $activeRole, $event->event_id);
        $canCheckIn = EventTicketAccess::canSell($event, $user);
        $canManagePosPin = (bool) app(AuthController::class)->possiblePosDestinations($user);

        return view('event-tickets.counter', compact('event', 'settings', 'sessions', 'offers', 'selling', 'temple', 'methods', 'eftTerminals', 'canManage', 'canCoordinate', 'recent',
            'canReturnToConsole', 'canUseDonationPos', 'canCheckIn', 'canManagePosPin'));
    }

    public function quote(Request $request, $event)
    {
        $event = $this->event($event);
        $p = EventTicketCounter::decode($request->input('cart_json'));
        try {
            $q = EventTicketService::quote($event, $p['cart'], 'counter', EventTicketCounter::session($event, $p['session_id']), $p['promo_code'], $p['donation']);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()]);
        }

        return response()->json(['ok' => true, 'subtotal' => $q['subtotal'], 'discount' => $q['discount'], 'donation' => $q['donation'], 'total' => $q['total'], 'seats' => $q['seats']]);
    }

    /** Cash sale (card sales go through the EFT terminal flow and land in EventTicketCounter). */
    public function storeCash(Request $request, $event)
    {
        $event = $this->event($event);
        $settings = EventTicketSetting::forEvent($event);
        if (!EventTicketService::isSelling($event, 'counter', $settings)) {
            return response()->json(['success' => false, 'message' => 'Ticket sales are closed.'], 422);
        }
        if (!in_array('Cash', $settings->counterMethods(), true)) {
            return response()->json(['success' => false, 'message' => 'Cash is not accepted for tickets.'], 422);
        }
        $v = $request->validate([
            'cart_json' => 'required|string',
            'customer_name' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile' => 'nullable|string|max:30',
            'client_ref' => 'nullable|string|max:64',
        ]);
        // A double-tap on Pay must not sell twice.
        if (!empty($v['client_ref'])) {
            $dupe = EventTicketOrder::where('event_id', $event->event_id)->where('transaction_id', 'CASH-' . $v['client_ref'])->first();
            if ($dupe) {
                return response()->json(['success' => true, 'order_id' => $dupe->id, 'reference' => $dupe->reference, 'print_url' => route('admin.events.tickets.print', [$event->slug ?? $event->event_id, $dupe->id])]);
            }
        }
        $p = EventTicketCounter::decode($v['cart_json']);
        try {
            $order = EventTicketService::createOrder($event, [
                'channel' => 'counter',
                'status' => 'Paid',
                'payment_method' => 'Cash',
                'transaction_id' => !empty($v['client_ref']) ? 'CASH-' . $v['client_ref'] : null,
                'session_id' => $p['session_id'],
                'cart' => $p['cart'],
                'promo_code' => $p['promo_code'],
                'donation' => $p['donation'],
                'customer_name' => $v['customer_name'] ?? null,
                'email' => $v['email'] ?? null,
                'mobile' => $v['mobile'] ?? null,
                'sold_by' => Auth::id(),
            ]);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'order_id' => $order->id,
            'reference' => $order->reference,
            'print_url' => route('admin.events.tickets.print', [$event->slug ?? $event->event_id, $order->id]),
        ]);
    }

    /** Printable tickets for one order (counter receipt printer or A4). */
    public function printOrder($event, int $order)
    {
        $event = $this->event($event);
        $order = EventTicketOrder::where('event_id', $event->event_id)->with(['items', 'passes.attendees', 'passes.type', 'session'])->findOrFail($order);
        $settings = EventTicketSetting::forEvent($event);
        $temple = Setting::templeBranding();

        return view('event-tickets.print', compact('event', 'order', 'settings', 'temple'));
    }

    // ------------------------------------------------------------------ door check-in

    public function checkinPage($event)
    {
        $event = $this->event($event);
        $sessions = EventTicketService::sessions($event);
        $temple = Setting::templeBranding();
        $settings = EventTicketSetting::forEvent($event);
        $canSellAtDoor = EventTicketService::isSelling($event, 'counter', $settings);

        return view('event-tickets.checkin', compact('event', 'sessions', 'temple', 'settings', 'canSellAtDoor'));
    }

    private function describe($attendees, ?int $sessionId): array
    {
        return $attendees->map(function (EventTicketAttendee $a) use ($sessionId) {
            $problem = EventTicketService::admitProblem($a, $sessionId);

            return [
                'id' => $a->id,
                'name' => $a->attendee_name ?: ($a->pass?->order?->customer_name ?: 'Guest'),
                'seat' => $a->seat_label ?: ('Seat ' . $a->seat_no),
                'type' => $a->pass?->type?->name ?? 'Ticket',
                'pass_number' => $a->pass?->pass_number,
                'reference' => $a->pass?->order?->reference,
                'checked_in_at' => $a->checked_in_at?->format('g:i A'),
                'checked_in_by' => $a->checked_in_at ? ($a->checker?->name ?? null) : null,
                'problem' => $problem,
                'addon' => $a->pass && (int) $a->pass->seats === 0,
            ];
        })->values()->all();
    }

    public function lookup(Request $request, $event)
    {
        $event = $this->event($event);
        $v = $request->validate(['code' => 'required|string|max:255', 'session_id' => 'nullable|integer', 'auto' => 'nullable|boolean']);
        $sessionId = !empty($v['session_id']) ? (int) $v['session_id'] : null;
        $found = EventTicketService::lookup($event, $v['code']);

        if (!$found) {
            // Fall back to a name/email/mobile search.
            $term = trim($v['code']);
            if (mb_strlen($term) >= 2) {
                $orders = EventTicketOrder::where('event_id', $event->event_id)->where('status', 'Paid')
                    ->where(fn ($q) => $q->where('customer_name', 'like', '%' . $term . '%')->orWhere('email', 'like', '%' . $term . '%')->orWhere('mobile', 'like', '%' . $term . '%'))
                    ->limit(10)->pluck('id');
                $attendeeMatches = EventTicketAttendee::where('event_id', $event->event_id)->where('attendee_name', 'like', '%' . $term . '%')->limit(30)->pluck('pass_id');
                $passIds = EventTicketPass::whereIn('order_id', $orders)->pluck('id')->merge($attendeeMatches)->unique();
                $attendees = EventTicketAttendee::whereIn('pass_id', $passIds)->with(['pass.type', 'pass.order', 'checker'])->orderBy('pass_id')->orderBy('seat_no')->limit(60)->get();
                if ($attendees->isNotEmpty()) {
                    return response()->json(['result' => 'search', 'attendees' => $this->describe($attendees, $sessionId)]);
                }
            }

            return response()->json(['result' => 'not_found', 'message' => 'No ticket found for that code.']);
        }

        $attendees = \Illuminate\Database\Eloquent\Collection::make($found['attendees'])->load('checker');
        // A single person's QR code admits them straight away.
        if ($found['kind'] === 'seat' && $request->boolean('auto')) {
            $a = $attendees->first();
            $problem = EventTicketService::admitProblem($a, $sessionId);
            if (!$problem && !$a->checked_in_at) {
                EventTicketService::checkIn($event, [$a->id], Auth::id(), $sessionId);
                $a->refresh()->load('checker');

                return response()->json(['result' => 'admitted', 'kind' => 'seat', 'attendees' => $this->describe(collect([$a]), $sessionId), 'stats' => $this->statsData($event)]);
            }
            $result = $problem ? 'invalid' : 'already';

            return response()->json(['result' => $result, 'kind' => 'seat', 'attendees' => $this->describe($attendees, $sessionId), 'stats' => $this->statsData($event)]);
        }

        return response()->json(['result' => 'found', 'kind' => $found['kind'], 'attendees' => $this->describe($attendees, $sessionId)]);
    }

    public function admit(Request $request, $event)
    {
        $event = $this->event($event);
        $v = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer', 'session_id' => 'nullable|integer']);
        $count = EventTicketService::checkIn($event, $v['ids'], Auth::id(), !empty($v['session_id']) ? (int) $v['session_id'] : null);

        return response()->json(['admitted' => $count, 'stats' => $this->statsData($event)]);
    }

    public function undo(Request $request, $event)
    {
        $event = $this->event($event);
        if (!EventTicketAccess::canCoordinate($event, Auth::user())) {
            return response()->json(['success' => false, 'message' => 'Ask a coordinator to undo a check-in.'], 403);
        }
        $v = $request->validate(['id' => 'required|integer']);
        $a = EventTicketAttendee::where('event_id', $event->event_id)->findOrFail($v['id']);
        $a->update(['checked_in_at' => null, 'checked_in_by' => null]);
        AuditLogService::log("Undid ticket check-in for {$a->token}", null, $event->event_id);

        return response()->json(['success' => true, 'stats' => $this->statsData($event)]);
    }

    private function statsData($event): array
    {
        $validPassIds = EventTicketPass::where('event_id', $event->event_id)->where('status', 'valid')->pluck('id');

        return [
            'sold' => (int) EventTicketPass::where('event_id', $event->event_id)->where('status', 'valid')->sum('seats'),
            'in' => EventTicketAttendee::whereIn('pass_id', EventTicketPass::whereIn('id', $validPassIds)->where('seats', '>', 0)->pluck('id'))->whereNotNull('checked_in_at')->count(),
        ];
    }

    public function stats($event)
    {
        return response()->json($this->statsData($this->event($event, 'view')));
    }

    /** Printable door list (backup if the internet drops). */
    public function doorList($event)
    {
        $event = $this->event($event, 'view');
        $attendees = EventTicketAttendee::where('event_id', $event->event_id)->whereHas('pass', fn ($q) => $q->where('status', 'valid')->where('seats', '>', 0))
            ->with(['pass.type', 'pass.order', 'pass.session'])->get()
            ->sortBy(fn ($a) => mb_strtolower(($a->pass->order->customer_name ?? '') . ' ' . $a->pass->pass_number . ' ' . $a->seat_no))->values();
        $temple = Setting::templeBranding();

        return view('event-tickets.door-list', compact('event', 'attendees', 'temple'));
    }
}
