<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * When a pooja can be booked: the weekly pattern of open slots (set by the office on
 * Operations › Slots & blocks), one-off blocks on top of it (a festival, lunch, a priest
 * away for an afternoon), and per-slot priest availability for the counter's calendar.
 *
 * Until the office saves a weekly pattern, every day offers DEFAULT_TIMES — the same
 * slots the booking screens have always listed — so nothing changes for existing data.
 * Blocks always apply.
 */
class BookingSlots
{
    public const DEFAULT_TIMES = ['09:00', '10:00', '11:00', '12:00', '14:00', '15:00', '16:00', '17:00'];

    /** Rows offered on the Slots & blocks grid. */
    public const GRID_TIMES = ['06:00', '07:00', '08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00', '17:00', '18:00', '19:00'];

    public const WEEKDAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    // ---------- Settings ----------

    /** @return array<int, string[]> ISO weekday (1 = Monday) => ['09:00', ...] */
    public static function weekly(): array
    {
        $saved = json_decode((string) Setting::get('booking_weekly_slots', ''), true);
        $weekly = [];
        foreach (self::WEEKDAYS as $day => $_) {
            $times = is_array($saved) && array_key_exists((string) $day, $saved) ? (array) $saved[(string) $day] : self::DEFAULT_TIMES;
            $weekly[$day] = self::cleanTimes($times);
        }

        return $weekly;
    }

    /** @param array<int|string, string[]> $weekly */
    public static function saveWeekly(array $weekly): void
    {
        $clean = [];
        foreach (self::WEEKDAYS as $day => $_) {
            $clean[(string) $day] = self::cleanTimes($weekly[$day] ?? $weekly[(string) $day] ?? []);
        }
        Setting::set('booking_weekly_slots', json_encode($clean));
    }

    public static function slotMinutes(): int
    {
        return max(15, (int) Setting::get('booking_slot_minutes', 60));
    }

    public static function minNoticeHours(): int
    {
        return max(0, (int) Setting::get('booking_min_notice_hours', 0));
    }

    public static function maxDaysAhead(): int
    {
        return max(1, (int) Setting::get('max_advance_booking_days', 90));
    }

    /** Every time that is open on at least one weekday, sorted — the rows of a week grid. */
    public static function allTimes(): array
    {
        $all = [];
        foreach (self::weekly() as $times) {
            $all = array_merge($all, $times);
        }
        $all = array_values(array_unique($all));
        sort($all);

        return $all ?: self::DEFAULT_TIMES;
    }

    public static function timesFor(string $date): array
    {
        return self::weekly()[Carbon::parse($date)->dayOfWeekIso] ?? [];
    }

    // ---------- Blocks ----------

    public static function blocksBetween(string $from, string $to): Collection
    {
        return DB::table('booking_blocks')
            ->where('start_date', '<=', $to)
            ->where('end_date', '>=', $from)
            ->orderBy('start_date')
            ->orderBy('start_time')
            ->get();
    }

    /**
     * A block covering [start, end) on $date. With $priestId, a block for that priest
     * counts too; without it only blocks for every priest do.
     */
    public static function blockOverlapping(string $date, string $start, string $end, ?string $priestId = null, ?Collection $blocks = null): ?object
    {
        $blocks ??= self::blocksBetween($date, $date);

        foreach ($blocks as $block) {
            if ($block->start_date > $date || $block->end_date < $date) {
                continue;
            }
            if ($block->priest_id !== null && (string) $block->priest_id !== (string) $priestId) {
                continue;
            }
            $bStart = $block->start_time ? substr($block->start_time, 0, 5) : '00:00';
            $bEnd = $block->end_time ? substr($block->end_time, 0, 5) : '24:00';
            if ($start < $bEnd && $end > $bStart) {
                return $block;
            }
        }

        return null;
    }

    public static function describeBlock(object $block): string
    {
        $from = Carbon::parse($block->start_date);
        $to = Carbon::parse($block->end_date);
        $days = $from->equalTo($to) ? $from->format('D j M Y') : $from->format('D j M') . ' – ' . $to->format('D j M Y');
        if (!$block->start_time && !$block->end_time) {
            return $days . ' · all day';
        }
        $s = $block->start_time ? self::label(substr($block->start_time, 0, 5)) : 'start of day';
        $e = $block->end_time ? self::label(substr($block->end_time, 0, 5)) : 'end of day';

        return "{$days} · {$s} – {$e}";
    }

    // ---------- Rules ----------

    public static function durationMinutes(?object $pooja): int
    {
        if (!$pooja) {
            return self::slotMinutes();
        }
        $name = strtoupper((string) ($pooja->pooja_name ?? ''));
        if (str_contains($name, 'ARCHANA')) {
            return 15;
        }
        if (str_contains($name, 'ABHISHEKA')) {
            return 60;
        }
        $duration = trim((string) ($pooja->duration ?? ''));

        return is_numeric($duration) && (int) $duration > 0 ? (int) $duration : 30;
    }

    /**
     * Why a booking can't start at $time on $date, or null when it can. Checks the slot is
     * in the weekly pattern, the pooja's whole duration avoids blocks and closed slots, it
     * is not in the past or inside the notice period, and not beyond the booking window.
     */
    public static function whyNotBookable(string $date, string $time, ?object $pooja = null, ?string $priestId = null, bool $enforceWindow = true): ?string
    {
        $time = substr($time, 0, 5);
        $times = self::timesFor($date);
        if (!in_array($time, $times, true)) {
            return 'That time is not an open booking slot on ' . Carbon::parse($date)->format('l j M') . '.';
        }

        $start = Carbon::parse("$date $time");
        if ($enforceWindow) {
            if ($start->lt(now()->addHours(self::minNoticeHours()))) {
                return self::minNoticeHours() > 0
                    ? 'Bookings need at least ' . self::minNoticeHours() . ' hours notice.'
                    : 'That slot has already started.';
            }
            if ($start->gt(now()->startOfDay()->addDays(self::maxDaysAhead() + 1))) {
                return 'Bookings open ' . self::maxDaysAhead() . ' days ahead.';
            }
        }

        $minutes = self::durationMinutes($pooja);
        $end = $start->copy()->addMinutes($minutes)->format('H:i');
        $endKey = $start->copy()->addMinutes($minutes)->isSameDay($start) ? $end : '24:00';

        $blocks = self::blocksBetween($date, $date);
        if ($block = self::blockOverlapping($date, $time, $endKey, null, $blocks)) {
            return 'Blocked by the office: ' . $block->reason . '.';
        }
        if ($priestId && ($block = self::blockOverlapping($date, $time, $endKey, $priestId, $blocks->whereNotNull('priest_id')))) {
            return 'That priest is away: ' . $block->reason . '.';
        }

        // A pooja longer than one slot also needs the following slots open.
        $step = self::slotMinutes();
        for ($t = $start->copy()->addMinutes($step); $t->format('H:i') < $endKey && $t->isSameDay($start); $t->addMinutes($step)) {
            if (!in_array($t->format('H:i'), $times, true)) {
                return 'This pooja runs to ' . self::label($end) . ', past the last open slot.';
            }
        }

        return null;
    }

    // ---------- Availability for the calendars ----------

    /**
     * The day's slots for one pooja, each with its state and who is free.
     *
     * @return array<int, array{time:string,label:string,state:string,note:string,free:int,priests:array}>
     */
    public static function day(string $date, ?int $poojaId): array
    {
        $pooja = $poojaId ? DB::table('poojas')->where('pooja_id', $poojaId)->first() : null;
        $priests = self::priests();
        $blocks = self::blocksBetween($date, $date);
        $onLeave = DB::table('leave_requests')->where('status', 'Approved')
            ->where('start_date', '<=', $date)->where('end_date', '>=', $date)
            ->pluck('priest_id')->map(fn ($id) => (string) $id)->all();

        $slots = [];
        foreach (self::timesFor($date) as $time) {
            $why = self::whyNotBookable($date, $time, $pooja);
            $list = [];
            $free = 0;
            foreach ($priests as $priest) {
                $id = (string) $priest->priest_id;
                if (in_array($id, $onLeave, true)) {
                    $state = 'leave';
                    $note = 'On leave';
                } elseif (self::blockOverlapping($date, $time, Carbon::parse("$date $time")->addMinutes(self::durationMinutes($pooja))->format('H:i'), $id, $blocks->whereNotNull('priest_id'))) {
                    $state = 'away';
                    $note = 'Away';
                } elseif ($why === null && $pooja && PriestAvailabilityService::isPriestAvailable($id, $pooja->pooja_id, $date, $time . ':00')) {
                    $state = 'free';
                    $note = 'Free';
                    $free++;
                } else {
                    $state = 'busy';
                    $note = 'Busy';
                }
                $list[] = ['id' => $id, 'name' => $priest->name, 'state' => $state, 'note' => $note];
            }

            if ($why !== null) {
                $slotEnd = Carbon::parse("$date $time")->addMinutes(self::slotMinutes());
                $block = self::blockOverlapping($date, $time, $slotEnd->isSameDay(Carbon::parse($date)) ? $slotEnd->format('H:i') : '24:00', null, $blocks);
                $state = $block ? 'blocked' : (str_contains($why, 'started') || str_contains($why, 'notice') ? 'past' : 'closed');
                $note = $block ? $block->reason : ($state === 'past' ? 'Past' : 'Not available');
            } elseif (!$pooja) {
                $state = 'open';
                $note = '';
            } elseif ($free === 0) {
                $state = 'full';
                $note = 'Booked';
            } else {
                $state = $free === 1 ? 'few' : 'open';
                $note = $free === 1 ? '1 priest free' : "{$free} priests free";
            }

            $slots[] = [
                'time' => $time,
                'label' => self::label($time),
                'state' => $state,
                'note' => $note,
                'free' => $free,
                'priests' => $list,
            ];
        }

        return $slots;
    }

    /**
     * Each day of a month, for the date picker: open, few (most capacity taken), full,
     * closed (no slots, blocked all day or outside the booking window) or past.
     *
     * @return array<string, string> 'Y-m-d' => state
     */
    public static function month(int $year, int $month): array
    {
        $first = Carbon::create($year, $month, 1)->startOfDay();
        $last = $first->copy()->endOfMonth()->startOfDay();
        $today = now()->startOfDay();
        $horizon = $today->copy()->addDays(self::maxDaysAhead());

        $activePriests = self::priests()->count();
        $booked = DB::table('pooja_bookings')
            ->whereBetween('booking_date', [$first->toDateString(), $last->toDateString()])
            ->where('booking_status', '!=', 'Cancelled')
            ->selectRaw('booking_date, COUNT(*) as n')
            ->groupBy('booking_date')
            ->pluck('n', 'booking_date');
        $leaves = DB::table('leave_requests')->where('status', 'Approved')
            ->where('start_date', '<=', $last->toDateString())->where('end_date', '>=', $first->toDateString())
            ->get();
        $blocks = self::blocksBetween($first->toDateString(), $last->toDateString());

        $out = [];
        for ($d = $first->copy(); $d->lte($last); $d->addDay()) {
            $date = $d->toDateString();
            if ($d->lt($today)) {
                $out[$date] = 'past';
                continue;
            }
            if ($d->gt($horizon)) {
                $out[$date] = 'closed';
                continue;
            }
            $openSlots = array_filter(self::timesFor($date), fn ($t) => !self::blockOverlapping($date, $t, Carbon::parse("$date $t")->addMinutes(self::slotMinutes())->format('H:i'), null, $blocks));
            $away = $leaves->filter(fn ($l) => $l->start_date <= $date && $l->end_date >= $date)->pluck('priest_id')->unique()->count();
            $capacity = count($openSlots) * max(0, $activePriests - $away);
            $taken = (int) ($booked[$date] ?? 0);

            if (!$openSlots) {
                $out[$date] = 'closed';
            } elseif ($capacity === 0 || $taken >= $capacity) {
                $out[$date] = 'full';
            } elseif ($taken >= $capacity * 0.7) {
                $out[$date] = 'few';
            } else {
                $out[$date] = 'open';
            }
        }

        return $out;
    }

    /** Priests who can take bookings, with their names. */
    public static function priests(): Collection
    {
        return DB::table('priests')
            ->join('users', 'priests.user_id', '=', 'users.id')
            ->whereIn('priests.employment_status', ['Active', 'On Leave'])
            ->orderBy('users.name')
            ->select('priests.priest_id', 'users.name')
            ->get();
    }

    public static function label(string $time): string
    {
        if ($time === '24:00') {
            return 'midnight';
        }

        return strtolower(Carbon::createFromFormat('H:i', substr($time, 0, 5))->format('g:i a'));
    }

    private static function cleanTimes(array $times): array
    {
        $out = [];
        foreach ($times as $t) {
            if (is_string($t) && preg_match('/^([01]\d|2[0-3]):[0-5]\d/', $t)) {
                $out[] = substr($t, 0, 5);
            }
        }
        $out = array_values(array_unique($out));
        sort($out);

        return $out;
    }
}
