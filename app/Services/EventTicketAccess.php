<?php

namespace App\Services;

use App\Models\Event;
use App\Models\RolePermission;
use App\Models\User;

/**
 * Who can do what with an event's tickets, by the existing event coordinator levels:
 *  - manage (settings, ticket types, refunds, complimentary, promo codes): event admin
 *  - run books / cash hand-over: entry (coordinator) and above, never pos
 *  - sell at the counter and check people in: pos / entry and above
 *  - view reports: any coordinator level
 * Admin, and roles with the events edit/add/view grants, get the matching tier.
 */
class EventTicketAccess
{
    public static function activeRole(?User $user): ?string
    {
        return $user ? session('active_role', $user->role) : null;
    }

    private static function level(Event $event, ?User $user, ?string $role): ?string
    {
        return $user && $role === 'Event Coordinator' ? EventCoordinatorLevel::of($event->event_id, $user->id) : null;
    }

    public static function canManage(Event $event, ?User $user, ?string $role = null): bool
    {
        $role ??= self::activeRole($user);
        if (!$user) {
            return false;
        }
        if ($role === 'Admin' || RolePermission::can($role, 'events', 'edit')) {
            return true;
        }

        return self::level($event, $user, $role) === 'admin';
    }

    public static function canCoordinate(Event $event, ?User $user, ?string $role = null): bool
    {
        $role ??= self::activeRole($user);
        if (self::canManage($event, $user, $role)) {
            return true;
        }
        $level = self::level($event, $user, $role);

        return $level === 'entry';
    }

    public static function canSell(Event $event, ?User $user, ?string $role = null): bool
    {
        $role ??= self::activeRole($user);
        if (!$user) {
            return false;
        }
        if (self::canManage($event, $user, $role) || RolePermission::can($role, 'donations', 'add')) {
            return true;
        }

        return EventCoordinatorLevel::atLeast(self::level($event, $user, $role), 'entry');
    }

    /**
     * Whether tickets are switched on for the event. Used by the links added to existing
     * pages (event portal, donation counter, public event page). Any failure reads as
     * "off", so those pages never break because of the ticketing module.
     */
    public static function enabledFor(?Event $event): bool
    {
        if (!$event) {
            return false;
        }
        try {
            return \App\Models\EventTicketSetting::where('event_id', $event->event_id)->where('enabled', true)->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Whether the public "Buy tickets" link should show. Any failure reads as "no". */
    public static function sellingOnline(?Event $event): bool
    {
        if (!$event || !$event->slug || !self::enabledFor($event)) {
            return false;
        }
        try {
            return EventTicketService::isSelling($event, 'online');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function canView(Event $event, ?User $user, ?string $role = null): bool
    {
        $role ??= self::activeRole($user);
        if (!$user) {
            return false;
        }
        if (self::canSell($event, $user, $role) || RolePermission::can($role, 'events', 'view')) {
            return true;
        }

        return self::level($event, $user, $role) !== null;
    }
}
