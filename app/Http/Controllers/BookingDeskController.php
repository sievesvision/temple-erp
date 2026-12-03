<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\RolePermission;
use App\Models\Setting;
use App\Services\BookingService;
use App\Services\BookingSlots;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The JSON behind the pooja booking calendars — the counter's New booking and Bookings
 * views, and the main portal's week view.
 *
 * The flow: a booking is either confirmed on the spot (the priest agreed in person or by
 * phone, and payment is taken straight away) or held as Pending ("awaiting priest") until
 * the priest or the office confirms it; payment is only ever taken on a confirmed booking.
 * At the counter a Pending booking can be changed or cancelled; a confirmed one can only
 * be paid — changing it is done in the main portal.
 */
class BookingDeskController extends Controller
{
    private function role(): ?string
    {
        $user = Auth::user();

        return $user ? session('active_role', $user->role) : null;
    }

    private function can(string $action): bool
    {
        $role = $this->role();

        return match ($action) {
            'view' => RolePermission::can($role, 'bookings', 'view') || RolePermission::can($role, 'bookings', 'add'),
            'add' => RolePermission::can($role, 'bookings', 'add'),
            // Changing a pending booking or taking payment — whoever can take bookings at
            // the counter can also finish them off.
            'counter' => RolePermission::can($role, 'bookings', 'add') || RolePermission::can($role, 'bookings', 'edit'),
            default => false,
        };
    }

    private function deny(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'You do not have access to pooja bookings.'], 403);
    }

    private function fail(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }

    // ---------- Reading ----------

    public function week(Request $request): JsonResponse
    {
        if (!$this->can('view')) {
            return $this->deny();
        }

        $start = Carbon::parse($request->query('start', now()->toDateString()))->startOfWeek(Carbon::MONDAY);
        $end = $start->copy()->addDays(6);

        $weekly = BookingSlots::weekly();
        $blocks = BookingSlots::blocksBetween($start->toDateString(), $end->toDateString());
        $leave = DB::table('leave_requests')->where('status', 'Approved')
            ->where('start_date', '<=', $end->toDateString())->where('end_date', '>=', $start->toDateString())
            ->get();

        $days = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $date = $d->toDateString();
            $away = $leave->filter(fn ($l) => $l->start_date <= $date && $l->end_date >= $date)->count();
            $days[] = [
                'date' => $date,
                'weekday' => $d->format('D'),
                'day' => $d->day,
                'label' => $d->format('l j F'),
                'today' => $d->isToday(),
                'times' => $weekly[$d->dayOfWeekIso] ?? [],
                'on_leave' => $away,
            ];
        }

        $bookings = $this->bookingQuery()
            ->whereBetween('pooja_bookings.booking_date', [$start->toDateString(), $end->toDateString()])
            ->when(!$request->boolean('include_cancelled'), fn ($q) => $q->where('pooja_bookings.booking_status', '!=', 'Cancelled'))
            ->when($request->filled('priest_id'), fn ($q) => $q->where('pooja_bookings.priest_id', $request->query('priest_id')))
            ->when($request->filled('pooja_id'), fn ($q) => $q->where('pooja_bookings.pooja_id', $request->query('pooja_id')))
            ->orderBy('pooja_bookings.booking_date')->orderBy('pooja_bookings.booking_time')
            ->get()
            ->map(fn ($b) => $this->present($b))
            ->values();

        return response()->json([
            'success' => true,
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'title' => $start->format('j') . ' – ' . $end->format('j F Y'),
            'slot_minutes' => BookingSlots::slotMinutes(),
            'times' => array_values(array_unique(array_merge(BookingSlots::allTimes(), $bookings->pluck('time')->all()))),
            'days' => $days,
            'blocks' => $blocks->map(fn ($b) => [
                'id' => $b->id,
                'start_date' => $b->start_date,
                'end_date' => $b->end_date,
                'start_time' => $b->start_time ? substr($b->start_time, 0, 5) : null,
                'end_time' => $b->end_time ? substr($b->end_time, 0, 5) : null,
                'priest_id' => $b->priest_id,
                'reason' => $b->reason,
            ])->values(),
            'bookings' => $bookings,
            'counts' => [
                'all' => $bookings->count(),
                'awaiting' => $bookings->where('status', 'awaiting')->count(),
                'to_collect' => $bookings->where('status', 'to_collect')->count(),
                'paid' => $bookings->where('status', 'paid')->count(),
            ],
        ]);
    }

    public function month(Request $request): JsonResponse
    {
        if (!$this->can('view')) {
            return $this->deny();
        }
        $month = Carbon::parse(($request->query('month') ?: now()->format('Y-m')) . '-01');

        return response()->json([
            'success' => true,
            'month' => $month->format('Y-m'),
            'title' => $month->format('F Y'),
            'first_weekday' => $month->dayOfWeekIso,
            'days' => BookingSlots::month($month->year, $month->month),
        ]);
    }

    public function day(Request $request): JsonResponse
    {
        if (!$this->can('view')) {
            return $this->deny();
        }
        $request->validate(['date' => 'required|date', 'pooja_id' => 'nullable|integer']);
        $date = Carbon::parse($request->query('date'));
        $poojaId = $request->query('pooja_id') ?: (int) Setting::get('custom_pooja_id') ?: null;

        $slots = BookingSlots::day($date->toDateString(), $poojaId ? (int) $poojaId : null);
        $leave = collect($slots[0]['priests'] ?? [])->where('state', 'leave')->count();

        return response()->json([
            'success' => true,
            'date' => $date->toDateString(),
            'label' => $date->format('l j F'),
            'summary' => BookingSlots::priests()->count() . ' priests' . ($leave ? " · {$leave} on leave" : ''),
            'slots' => $slots,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        if (!$this->can('view')) {
            return $this->deny();
        }
        $row = $this->bookingQuery()->where('pooja_bookings.booking_id', $id)->first();
        if (!$row) {
            return $this->fail('Booking not found.', 404);
        }

        $history = DB::table('booking_status_logs')
            ->leftJoin('users', 'booking_status_logs.changed_by', '=', 'users.id')
            ->where('booking_id', $id)
            ->orderBy('booking_status_logs.created_at')
            ->get(['booking_status_logs.remarks', 'booking_status_logs.status_to', 'booking_status_logs.created_at', 'users.name'])
            ->map(fn ($h) => [
                'text' => $h->remarks ?: "Status set to {$h->status_to}",
                'by' => $h->name,
                'at' => Carbon::parse($h->created_at)->format('j M, g:i a'),
            ]);

        return response()->json(['success' => true, 'booking' => $this->present($row) + ['history' => $history]]);
    }

    public function devotees(Request $request): JsonResponse
    {
        if (!$this->can('add')) {
            return $this->deny();
        }
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['success' => true, 'devotees' => []]);
        }

        $digits = preg_replace('/\D/', '', $q);
        $rows = DB::table('devotees')
            ->join('users', 'devotees.user_id', '=', 'users.id')
            ->where(function ($w) use ($q, $digits) {
                $w->where('users.name', 'like', "%{$q}%")->orWhere('users.email', 'like', "%{$q}%");
                if (strlen($digits) >= 3) {
                    $w->orWhere('users.mobile', 'like', "%{$digits}%");
                }
            })
            ->orderBy('users.name')
            ->limit(8)
            ->get(['devotees.devotee_id', 'users.name', 'users.mobile', 'users.email']);

        $counts = DB::table('pooja_bookings')->whereIn('devotee_id', $rows->pluck('devotee_id'))
            ->selectRaw('devotee_id, COUNT(*) as n')->groupBy('devotee_id')->pluck('n', 'devotee_id');

        return response()->json(['success' => true, 'devotees' => $rows->map(fn ($r) => [
            'devotee_id' => $r->devotee_id,
            'name' => $r->name,
            'mobile' => $r->mobile,
            'email' => str_ends_with((string) $r->email, '@templeconnect.com') ? '' : $r->email,
            'bookings' => (int) ($counts[$r->devotee_id] ?? 0),
        ])]);
    }

    // ---------- Changing ----------

    public function store(Request $request): JsonResponse
    {
        if (!$this->can('add')) {
            return $this->deny();
        }

        $isCustom = $request->boolean('custom_pooja');
        $hasDevotee = $request->filled('devotee_id');
        $validated = $request->validate([
            'pooja_id' => $isCustom ? 'nullable' : 'required|exists:poojas,pooja_id',
            'custom_pooja_label' => $isCustom ? 'required|string|max:255' : 'nullable',
            'custom_fee' => $isCustom ? 'required|numeric|min:0' : 'nullable',
            'booking_date' => 'required|date',
            'booking_time' => 'required|date_format:H:i',
            'priest_id' => 'nullable|exists:priests,priest_id',
            'confirm' => 'required|in:now,later',
            'devotee_id' => 'nullable|exists:devotees,devotee_id',
            'devotee_name' => $hasDevotee ? 'nullable' : 'required|string|max:255',
            'devotee_mobile' => $hasDevotee ? 'nullable' : 'required|digits:10',
            'devotee_email' => $hasDevotee ? 'nullable' : 'required|email|max:255',
            'participant_details' => 'nullable|string|max:2000',
        ], [
            'devotee_mobile.digits' => 'Enter the devotee\'s 10-digit mobile number.',
            'devotee_email.required' => 'Enter an email so the devotee gets their confirmation.',
        ]);

        if ($validated['confirm'] === 'now' && empty($validated['priest_id'])) {
            return $this->fail('Choose the priest who agreed to this booking.');
        }

        $poojaId = $isCustom ? (int) Setting::get('custom_pooja_id') : (int) $validated['pooja_id'];
        if (!$poojaId) {
            return $this->fail('Custom pooja is not set up yet — ask an admin.');
        }

        $user = Auth::user();
        $priestName = !empty($validated['priest_id'])
            ? DB::table('priests')->join('users', 'priests.user_id', '=', 'users.id')->where('priest_id', $validated['priest_id'])->value('users.name')
            : null;

        try {
            $booking = (new BookingService())->create([
                'pooja_id' => $poojaId,
                'custom_pooja_label' => $isCustom ? $validated['custom_pooja_label'] : null,
                'custom_fee' => $isCustom ? $validated['custom_fee'] : null,
                'booking_date' => $validated['booking_date'],
                'booking_time' => $validated['booking_time'] . ':00',
                'booking_type' => 'Offline',
                'payment_method' => 'Cash',
                'payment_status' => 'Pending',
                'booking_status' => $validated['confirm'] === 'now' ? 'Confirmed' : 'Pending',
                'priest_id' => $validated['priest_id'] ?? null,
                'require_priest' => true,
                'enforce_slots' => true,
                'defer_confirmation_email' => $validated['confirm'] === 'now',
                'devotee_id' => $validated['devotee_id'] ?? null,
                'devotee_name' => $validated['devotee_name'] ?? null,
                'devotee_mobile' => $validated['devotee_mobile'] ?? null,
                'devotee_email' => $validated['devotee_email'] ?? null,
                'participant_details' => $validated['participant_details'] ?? null,
                'remarks' => $validated['confirm'] === 'now'
                    ? "Booked at the counter by {$user->name}; confirmed verbally with {$priestName}."
                    : "Requested at the counter by {$user->name}; awaiting the priest's confirmation.",
            ], $this->role() ?? 'Staff', $user->id);
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        $row = $this->bookingQuery()->where('pooja_bookings.booking_id', $booking->booking_id)->first();

        return response()->json([
            'success' => true,
            'message' => $validated['confirm'] === 'now'
                ? "Booking #{$booking->booking_id} confirmed — take the payment now."
                : "Booking #{$booking->booking_id} is held for the priest to confirm. Take payment once it's confirmed.",
            'booking' => $this->present($row),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (!$this->can('counter')) {
            return $this->deny();
        }
        $booking = Booking::find($id);
        if (!$booking) {
            return $this->fail('Booking not found.', 404);
        }
        $validated = $request->validate([
            'booking_date' => 'nullable|date',
            'booking_time' => 'nullable|date_format:H:i',
            'priest_id' => 'nullable|exists:priests,priest_id',
            'participant_details' => 'nullable|string|max:2000',
        ]);

        $data = [];
        if (!empty($validated['booking_date'])) {
            $data['booking_date'] = $validated['booking_date'];
        }
        if (!empty($validated['booking_time'])) {
            $data['booking_time'] = $validated['booking_time'] . ':00';
        }
        if ($request->has('priest_id')) {
            $data['priest_id'] = $validated['priest_id'] ?? null;
        }
        if ($request->has('participant_details')) {
            $data['participant_details'] = $validated['participant_details'] ?? null;
        }

        try {
            (new BookingService())->updatePending($booking, $data, Auth::id());
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->ok($id, "Booking #{$id} updated.");
    }

    public function confirm(Request $request, int $id): JsonResponse
    {
        if (!$this->can('counter')) {
            return $this->deny();
        }
        $booking = Booking::find($id);
        if (!$booking) {
            return $this->fail('Booking not found.', 404);
        }
        $validated = $request->validate(['priest_id' => 'nullable|exists:priests,priest_id']);
        $priestId = $validated['priest_id'] ?? $booking->priest_id;
        if (!$priestId) {
            return $this->fail('Choose the priest who agreed to this booking.');
        }
        $priestName = DB::table('priests')->join('users', 'priests.user_id', '=', 'users.id')->where('priest_id', $priestId)->value('users.name');

        try {
            (new BookingService())->confirm($booking, $priestId, Auth::id(), 'Confirmed verbally with ' . $priestName . ' at the counter by ' . Auth::user()->name . '.');
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->ok($id, "Booking #{$id} confirmed — the devotee has been emailed.");
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        if (!$this->can('counter')) {
            return $this->deny();
        }
        $booking = Booking::find($id);
        if (!$booking) {
            return $this->fail('Booking not found.', 404);
        }
        if ($booking->booking_status !== 'Pending') {
            return $this->fail('A confirmed booking can only be cancelled by the office in the main portal.');
        }

        try {
            (new BookingService())->cancel($booking, $this->role() ?? 'Staff', Auth::id(), trim('Cancelled at the counter. ' . $request->input('reason', '')));
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->ok($id, "Booking #{$id} cancelled.");
    }

    /** Cash or bank transfer taken at the counter. Card goes through the EFT terminal flow. */
    public function pay(Request $request, int $id): JsonResponse
    {
        if (!$this->can('counter')) {
            return $this->deny();
        }
        $booking = Booking::find($id);
        if (!$booking) {
            return $this->fail('Booking not found.', 404);
        }
        $validated = $request->validate([
            'payment_method' => 'required|in:Cash,Bank Transfer',
            'reference' => 'nullable|string|max:100',
        ]);

        try {
            (new BookingService())->markPaid($booking, $validated['payment_method'], $validated['reference'] ?? null, Auth::id());
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->ok($id, "Booking #{$id} paid — the devotee has been emailed their receipt.");
    }

    private function ok(int $id, string $message): JsonResponse
    {
        $row = $this->bookingQuery()->where('pooja_bookings.booking_id', $id)->first();

        return response()->json(['success' => true, 'message' => $message, 'booking' => $row ? $this->present($row) : null]);
    }

    // ---------- Shape ----------

    private function bookingQuery()
    {
        return DB::table('pooja_bookings')
            ->join('poojas', 'pooja_bookings.pooja_id', '=', 'poojas.pooja_id')
            ->leftJoin('devotees', 'pooja_bookings.devotee_id', '=', 'devotees.devotee_id')
            ->leftJoin('users as devotee_user', 'devotees.user_id', '=', 'devotee_user.id')
            ->leftJoin('priests', 'pooja_bookings.priest_id', '=', 'priests.priest_id')
            ->leftJoin('users as priest_user', 'priests.user_id', '=', 'priest_user.id')
            ->select(
                'pooja_bookings.*',
                'poojas.pooja_name',
                'poojas.duration',
                'devotee_user.name as devotee_name',
                'devotee_user.mobile as devotee_mobile',
                'devotee_user.email as devotee_email',
                'priest_user.name as priest_name'
            );
    }

    public static function statusKey(object $b): string
    {
        return match (true) {
            $b->booking_status === 'Cancelled' => 'cancelled',
            $b->booking_status === 'Pending' => 'awaiting',
            $b->booking_status === 'Completed' => 'completed',
            $b->payment_status === 'Paid' => 'paid',
            default => 'to_collect',
        };
    }

    public const STATUS_LABELS = [
        'awaiting' => 'Awaiting priest',
        'to_collect' => 'To collect',
        'paid' => 'Paid',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    private function present(object $b): array
    {
        $status = self::statusKey($b);
        $time = substr((string) $b->booking_time, 0, 5);
        $minutes = BookingSlots::durationMinutes($b);
        $start = Carbon::parse("{$b->booking_date} {$time}");
        $end = $start->copy()->addMinutes($minutes);
        $email = (string) ($b->devotee_email ?? '');

        return [
            'id' => $b->booking_id,
            'date' => $b->booking_date,
            'date_label' => $start->format('D j M'),
            'time' => $time,
            'end' => $end->format('H:i'),
            'time_label' => BookingSlots::label($time) . '–' . BookingSlots::label($end->format('H:i')),
            'minutes' => $minutes,
            'pooja' => $b->custom_pooja_label ?: $b->pooja_name,
            'pooja_id' => $b->pooja_id,
            'devotee' => $b->devotee_name ?: 'Devotee',
            'mobile' => $b->devotee_mobile,
            'email' => str_ends_with($email, '@templeconnect.com') ? '' : $email,
            'priest_id' => $b->priest_id,
            'priest' => $b->priest_name,
            'notes' => $b->participant_details,
            'amount' => (float) $b->total_amount,
            'booking_status' => $b->booking_status,
            'payment_status' => $b->payment_status,
            'payment_method' => $b->payment_method,
            'status' => $status,
            'status_label' => self::STATUS_LABELS[$status],
            'can' => [
                'edit' => $status === 'awaiting',
                'confirm' => $status === 'awaiting',
                'cancel' => $status === 'awaiting',
                'pay' => $status === 'to_collect' || ($status === 'completed' && $b->payment_status !== 'Paid'),
            ],
        ];
    }
}
