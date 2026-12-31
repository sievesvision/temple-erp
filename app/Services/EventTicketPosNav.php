<?php

namespace App\Services;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PosDonationController;
use App\Models\Event;
use App\Models\EventTicketSetting;
use App\Models\User;

/**
 * The ticket POS menu: everything for an event's tickets (selling, check-in, dashboard,
 * orders, ticket types, design, settings …) opens inside the one ticket POS screen. Each
 * entry is shown only to people allowed to use it (see EventTicketAccess).
 */
class EventTicketPosNav
{
    /** Manager sections, grouped as they appear in the side menu. */
    public const GROUPS = [
        'dashboard' => ['label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'tabs' => ['dashboard' => 'Dashboard']],
        'orders' => ['label' => 'Orders', 'icon' => 'bi-receipt-cutoff', 'tabs' => ['orders' => 'Bookings', 'attendees' => 'Attendees', 'waitlist' => 'Waitlist']],
        'setup' => ['label' => 'Ticket types', 'icon' => 'bi-tags', 'tabs' => ['types' => 'Ticket types', 'sessions' => 'Sessions', 'promos' => 'Promo codes', 'questions' => 'Questions']],
        'design' => ['label' => 'Design', 'icon' => 'bi-palette', 'tabs' => ['design' => 'Ticket design']],
        'books' => ['label' => 'Books & cash', 'icon' => 'bi-journal-text', 'tabs' => ['books' => 'Paper books', 'cash' => 'Cash hand-over']],
        'settings' => ['label' => 'Settings', 'icon' => 'bi-gear', 'tabs' => ['settings' => 'Settings']],
    ];

    /** Tabs that need the manage level; the rest need coordinate (books, cash, waitlist) or view. */
    private const MANAGE_TABS = ['types', 'sessions', 'promos', 'questions', 'design', 'settings'];
    private const COORDINATE_TABS = ['books', 'cash', 'waitlist'];

    public static function groupOf(string $tab): string
    {
        foreach (self::GROUPS as $key => $group) {
            if (isset($group['tabs'][$tab])) {
                return $key;
            }
        }

        return 'dashboard';
    }

    public static function allowedTab(string $tab, array $can): bool
    {
        if (in_array($tab, self::MANAGE_TABS, true)) {
            return $can['manage'];
        }
        if (in_array($tab, self::COORDINATE_TABS, true)) {
            return $can['coordinate'];
        }

        return $can['manager'];
    }

    /** What this person may do here. */
    public static function can(Event $event, ?User $user): array
    {
        $role = EventTicketAccess::activeRole($user);
        $level = $user && $role === 'Event Coordinator' ? EventCoordinatorLevel::of((int) $event->event_id, $user->id) : null;
        $posOnly = $role === 'Event Coordinator' && $level === 'pos';
        $manage = EventTicketAccess::canManage($event, $user);
        $coordinate = EventTicketAccess::canCoordinate($event, $user);
        $sell = EventTicketAccess::canSell($event, $user);
        $view = EventTicketAccess::canView($event, $user);

        return [
            'manage' => $manage,
            'coordinate' => $coordinate,
            'sell' => $sell,
            'view' => $view,
            // A pos-level counter user only sells and checks in.
            'manager' => $view && !($posOnly && !$coordinate),
            'portal' => !$posOnly,
            'donation_pos' => $user ? app(PosDonationController::class)->canUsePos($user, $role, $event->event_id) : false,
            'pos_pin' => $user ? (bool) app(AuthController::class)->possiblePosDestinations($user) : false,
        ];
    }

    /**
     * Side-menu entries. Sell, Recent and Check-in switch views inside the counter screen
     * (no reload); the others open their section in the same layout.
     */
    public static function items(Event $event, array $can, ?EventTicketSetting $settings = null): array
    {
        $key = $event->slug ?? $event->event_id;
        $counter = route('admin.events.tickets.counter', $key);
        $manager = route('admin.events.tickets', $key);
        $items = [];
        if ($can['sell']) {
            $items[] = ['key' => 'entry', 'label' => 'Sell', 'icon' => 'bi-cart-plus', 'url' => $counter, 'view' => 'entry'];
            $items[] = ['key' => 'recent', 'label' => 'Recent', 'icon' => 'bi-clock-history', 'url' => $counter . '?view=recent', 'view' => 'recent'];
            $items[] = ['key' => 'checkin', 'label' => 'Check-in', 'icon' => 'bi-qr-code-scan', 'url' => $counter . '?view=checkin', 'view' => 'checkin'];
        }
        if ($can['manager']) {
            foreach (self::GROUPS as $groupKey => $group) {
                $tabs = array_keys(array_filter($group['tabs'], fn ($label, $tab) => self::allowedTab($tab, $can), ARRAY_FILTER_USE_BOTH));
                if (!$tabs) {
                    continue;
                }
                $items[] = ['key' => $groupKey, 'label' => $group['label'], 'icon' => $group['icon'], 'url' => $manager . '?tab=' . $tabs[0], 'view' => null, 'divider' => $groupKey === 'dashboard' && $can['sell']];
            }
        }

        return $items;
    }

    /** The visible sub-tabs of a group, for the strip above a section. */
    public static function tabsFor(string $group, array $can): array
    {
        return array_filter(self::GROUPS[$group]['tabs'] ?? [], fn ($label, $tab) => self::allowedTab($tab, $can), ARRAY_FILTER_USE_BOTH);
    }
}
