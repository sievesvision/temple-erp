<?php

namespace App\Http\Controllers;

use App\Models\RolePermission;
use App\Models\Setting;
use App\Services\AuditLogService;
use App\Services\BookingSlots;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Operations › Slots & blocks — what the counter, the website and devotees can book.
 * The weekly pattern of open slots, the booking window, and one-off blocks.
 */
class BookingSlotsController extends Controller
{
    private function authorise(string $action = 'edit'): void
    {
        $user = Auth::user();
        if (!$user || !RolePermission::can(session('active_role', $user->role), 'bookings', $action)) {
            abort(403, 'Unauthorized access.');
        }
    }

    public function index()
    {
        $this->authorise('view');
        $canEdit = RolePermission::can(session('active_role', Auth::user()->role), 'bookings', 'edit');

        $blocks = DB::table('booking_blocks')
            ->leftJoin('priests', 'booking_blocks.priest_id', '=', 'priests.priest_id')
            ->leftJoin('users', 'priests.user_id', '=', 'users.id')
            ->where('booking_blocks.end_date', '>=', now()->toDateString())
            ->orderBy('booking_blocks.start_date')->orderBy('booking_blocks.start_time')
            ->get(['booking_blocks.*', 'users.name as priest_name']);

        $leave = DB::table('leave_requests')
            ->join('priests', 'leave_requests.priest_id', '=', 'priests.priest_id')
            ->join('users', 'priests.user_id', '=', 'users.id')
            ->where('leave_requests.status', 'Approved')
            ->where('leave_requests.end_date', '>=', now()->toDateString())
            ->orderBy('leave_requests.start_date')
            ->get(['leave_requests.start_date', 'leave_requests.end_date', 'users.name']);

        return view('admin.booking-slots', [
            'weekly' => BookingSlots::weekly(),
            'gridTimes' => array_values(array_unique(array_merge(BookingSlots::GRID_TIMES, BookingSlots::allTimes()))),
            'weekdays' => BookingSlots::WEEKDAYS,
            'slotMinutes' => BookingSlots::slotMinutes(),
            'minNotice' => BookingSlots::minNoticeHours(),
            'maxDays' => BookingSlots::maxDaysAhead(),
            'blocks' => $blocks,
            'leave' => $leave,
            'priests' => BookingSlots::priests(),
            'canEdit' => $canEdit,
        ]);
    }

    public function saveWeekly(Request $request)
    {
        $this->authorise();
        $validated = $request->validate([
            'slots' => 'nullable|array',
            'slots.*' => 'array',
            'slots.*.*' => 'string|date_format:H:i',
            'slot_minutes' => 'required|integer|in:15,30,45,60,90,120',
            'min_notice_hours' => 'required|integer|min:0|max:168',
            'max_days_ahead' => 'required|integer|min:1|max:365',
        ]);

        BookingSlots::saveWeekly($validated['slots'] ?? []);
        Setting::set('booking_slot_minutes', $validated['slot_minutes']);
        Setting::set('booking_min_notice_hours', $validated['min_notice_hours']);
        Setting::set('max_advance_booking_days', $validated['max_days_ahead']);
        AuditLogService::log('Updated the weekly pooja booking slots.');

        return redirect()->route('admin.booking-slots.index')->with('success', 'Weekly slots saved — the counter and booking pages use them straight away.');
    }

    public function storeBlock(Request $request)
    {
        $this->authorise();
        $validated = $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'all_day' => 'nullable|boolean',
            'start_time' => 'nullable|required_unless:all_day,1|date_format:H:i',
            'end_time' => 'nullable|required_unless:all_day,1|date_format:H:i|after:start_time',
            'priest_id' => 'nullable|exists:priests,priest_id',
            'reason' => 'required|string|max:255',
            'confirm_conflicts' => 'nullable|boolean',
        ]);

        $allDay = $request->boolean('all_day');
        $block = [
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?? $validated['start_date'],
            'start_time' => $allDay ? null : $validated['start_time'] . ':00',
            'end_time' => $allDay ? null : $validated['end_time'] . ':00',
            'priest_id' => $validated['priest_id'] ?? null,
            'reason' => $validated['reason'],
        ];

        // Bookings already inside the block are listed first rather than silently left
        // there — the office reschedules them (or confirms the block anyway).
        $conflicts = DB::table('pooja_bookings')
            ->join('poojas', 'pooja_bookings.pooja_id', '=', 'poojas.pooja_id')
            ->where('pooja_bookings.booking_status', '!=', 'Cancelled')
            ->whereBetween('pooja_bookings.booking_date', [$block['start_date'], $block['end_date']])
            ->when($block['priest_id'], fn ($q) => $q->where('pooja_bookings.priest_id', $block['priest_id']))
            ->when(!$allDay, fn ($q) => $q->where('pooja_bookings.booking_time', '<', $block['end_time'])->where('pooja_bookings.booking_time', '>=', $block['start_time']))
            ->orderBy('pooja_bookings.booking_date')->orderBy('pooja_bookings.booking_time')
            ->get(['pooja_bookings.booking_id', 'pooja_bookings.booking_date', 'pooja_bookings.booking_time', 'poojas.pooja_name', 'pooja_bookings.custom_pooja_label']);

        if ($conflicts->isNotEmpty() && !$request->boolean('confirm_conflicts')) {
            return redirect()->route('admin.booking-slots.index')
                ->withInput()
                ->with('block_conflicts', $conflicts->map(fn ($c) => [
                    'id' => $c->booking_id,
                    'text' => '#' . $c->booking_id . ' · ' . ($c->custom_pooja_label ?: $c->pooja_name) . ' · ' . Carbon::parse($c->booking_date)->format('D j M') . ' ' . BookingSlots::label(substr($c->booking_time, 0, 5)),
                ])->all());
        }

        DB::table('booking_blocks')->insert($block + ['created_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]);
        AuditLogService::log("Blocked pooja bookings: {$block['reason']} ({$block['start_date']} to {$block['end_date']}).");

        $message = 'Block added.';
        if ($conflicts->isNotEmpty()) {
            $message .= ' ' . $conflicts->count() . ' existing booking(s) fall inside it — reschedule them from Pooja bookings.';
        }

        return redirect()->route('admin.booking-slots.index')->with('success', $message);
    }

    public function destroyBlock(int $id)
    {
        $this->authorise();
        $block = DB::table('booking_blocks')->where('id', $id)->first();
        if ($block) {
            DB::table('booking_blocks')->where('id', $id)->delete();
            AuditLogService::log("Removed pooja booking block: {$block->reason}.");
        }

        return redirect()->route('admin.booking-slots.index')->with('success', 'Block removed.');
    }
}
