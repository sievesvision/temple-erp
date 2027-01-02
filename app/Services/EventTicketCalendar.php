<?php

namespace App\Services;

use App\Models\EventTicketOrder;
use Carbon\Carbon;

/** "Add to calendar" for a ticket booking: Google and Outlook links, and an .ics file for Apple. */
class EventTicketCalendar
{
    /** Start/end in the app timezone, or null when the date is not set yet. */
    public static function times(EventTicketOrder $order): ?array
    {
        $event = $order->event;
        $session = $order->session;
        $tz = config('app.timezone');

        if ($session && $session->starts_at) {
            $start = $session->starts_at->copy()->setTimezone($tz);
            $end = $session->ends_at ? $session->ends_at->copy()->setTimezone($tz) : $start->copy()->addHours(3);
        } elseif ($event && !$event->date_tbc && $event->event_date) {
            $day = Carbon::parse($event->event_date, $tz)->format('Y-m-d');
            if (!$event->start_time) {
                return ['start' => Carbon::parse($day, $tz), 'end' => Carbon::parse($day, $tz)->addDay(), 'all_day' => true];
            }
            $start = Carbon::parse($day . ' ' . $event->start_time, $tz);
            $end = $event->end_time ? Carbon::parse($day . ' ' . $event->end_time, $tz) : $start->copy()->addHours(3);
            if ($end->lte($start)) {
                $end->addDay();
            }
        } else {
            return null;
        }

        return ['start' => $start, 'end' => $end, 'all_day' => false];
    }

    public static function details(EventTicketOrder $order): string
    {
        return 'Booking ' . $order->reference . '. Your tickets: '
            . route('event-tickets.view', ['reference' => $order->reference, 'token' => $order->access_token]);
    }

    public static function title(EventTicketOrder $order): string
    {
        return (string) ($order->event->event_name ?? 'Event') . ($order->session ? ' · ' . $order->session->name : '');
    }

    public static function googleUrl(EventTicketOrder $order): ?string
    {
        $t = self::times($order);
        if (!$t) {
            return null;
        }
        $dates = $t['all_day']
            ? $t['start']->format('Ymd') . '/' . $t['end']->format('Ymd')
            : $t['start']->copy()->utc()->format('Ymd\THis\Z') . '/' . $t['end']->copy()->utc()->format('Ymd\THis\Z');

        return 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action' => 'TEMPLATE',
            'text' => self::title($order),
            'dates' => $dates,
            'details' => self::details($order),
            'location' => (string) ($order->event->location ?? ''),
        ]);
    }

    public static function outlookUrl(EventTicketOrder $order): ?string
    {
        $t = self::times($order);
        if (!$t) {
            return null;
        }

        return 'https://outlook.live.com/calendar/0/deeplink/compose?' . http_build_query([
            'path' => '/calendar/action/compose',
            'rru' => 'addevent',
            'subject' => self::title($order),
            'startdt' => $t['all_day'] ? $t['start']->format('Y-m-d') : $t['start']->toIso8601String(),
            'enddt' => $t['all_day'] ? $t['end']->format('Y-m-d') : $t['end']->toIso8601String(),
            'allday' => $t['all_day'] ? 'true' : 'false',
            'body' => self::details($order),
            'location' => (string) ($order->event->location ?? ''),
        ]);
    }

    /** iCalendar text (Apple Calendar, and any other calendar app). */
    public static function ics(EventTicketOrder $order): ?string
    {
        $t = self::times($order);
        if (!$t) {
            return null;
        }
        $esc = fn (string $v) => str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], $v);
        $when = $t['all_day']
            ? ['DTSTART;VALUE=DATE:' . $t['start']->format('Ymd'), 'DTEND;VALUE=DATE:' . $t['end']->format('Ymd')]
            : ['DTSTART:' . $t['start']->copy()->utc()->format('Ymd\THis\Z'), 'DTEND:' . $t['end']->copy()->utc()->format('Ymd\THis\Z')];
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'tickets';

        $lines = array_merge([
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//' . $host . '//Event tickets//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:' . $order->reference . '@' . $host,
            'DTSTAMP:' . now()->utc()->format('Ymd\THis\Z'),
        ], $when, [
            'SUMMARY:' . $esc(self::title($order)),
            'DESCRIPTION:' . $esc(self::details($order)),
            'LOCATION:' . $esc((string) ($order->event->location ?? '')),
            'END:VEVENT',
            'END:VCALENDAR',
        ]);

        return implode("\r\n", $lines) . "\r\n";
    }
}
