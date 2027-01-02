<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventTicketOrder;
use App\Models\EventTicketPass;
use App\Models\EventTicketSetting;

/**
 * Ticket sales for the event portal (dashboard and All Transactions). Ticket money is what
 * the buyer paid less refunds and less any donation added to the booking: that donation is
 * already a donation row in the portal, so it is never counted twice.
 */
class EventTicketPortalSummary
{
    /** Null when the event has never had ticketing set up. */
    public static function forEvent(Event $event): ?array
    {
        $settings = EventTicketSetting::where('event_id', $event->event_id)->first();
        $orders = EventTicketOrder::where('event_id', $event->event_id)
            ->whereIn('status', ['Paid', 'Refunded'])
            ->withCount(['passes as tickets_count' => fn ($q) => $q->where('seats', '>', 0)])
            ->orderByDesc('paid_at')->orderByDesc('id')
            ->get();
        if (!$settings && $orders->isEmpty()) {
            return null;
        }

        // Sandbox (test mode) bookings took no real money, so they count for nothing here.
        $money = fn (EventTicketOrder $o) => $o->stripe_mode === 'test' ? 0.0 : round(max(0, $o->netAmount() - (float) $o->donation_amount), 2);
        $orders->each(function (EventTicketOrder $o) use ($money) {
            $o->ticket_money = $money($o);
            $o->when_at = $o->paid_at ?: $o->created_at;
        });
        $paid = $orders->where('status', 'Paid');

        $byMethod = [];
        foreach ($orders as $o) {
            if ($o->ticket_money <= 0) {
                continue;
            }
            $m = self::methodLabel($o);
            $byMethod[$m] = round(($byMethod[$m] ?? 0) + $o->ticket_money, 2);
        }
        arsort($byMethod);

        $seatsSold = (int) EventTicketPass::where('event_id', $event->event_id)->where('status', 'valid')->sum('seats');
        $inBooks = (int) EventTicketPass::where('event_id', $event->event_id)->where('status', 'unsold')->sum('seats');
        $left = $settings ? EventTicketService::seatsRemaining($event, $settings) : null;

        $today = now()->toDateString();
        $weekStart = now()->startOfWeek();

        return [
            'enabled' => (bool) ($settings?->enabled),
            'orders' => $orders,
            'income' => round($orders->sum('ticket_money'), 2),
            'booking_count' => $paid->count(),
            'seats_sold' => $seatsSold,
            'seats_in_books' => $inBooks,
            'seats_left' => $left,
            'capacity' => $settings?->capacity,
            'today' => round($orders->filter(fn ($o) => $o->when_at && $o->when_at->toDateString() === $today)->sum('ticket_money'), 2),
            'this_week' => round($orders->filter(fn ($o) => $o->when_at && $o->when_at->gte($weekStart))->sum('ticket_money'), 2),
            'refunded' => round($orders->sum(fn ($o) => (float) $o->refunded_amount), 2),
            'by_method' => $byMethod,
        ];
    }

    public static function methodLabel(EventTicketOrder $o): string
    {
        if ($o->channel === 'comp') {
            return 'Complimentary';
        }

        return match ($o->payment_method) {
            'Stripe' => 'Card (online)',
            'EFT Terminal' => 'EFT Terminal',
            null, '' => $o->channel === 'book' ? 'Cash' : 'Unspecified',
            default => $o->payment_method,
        };
    }
}
