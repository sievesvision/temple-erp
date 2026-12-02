<?php

namespace App\Services;

use App\Models\RolePermission;
use Illuminate\Support\Facades\Auth;

/**
 * The admin navigation, defined ONCE. The sidebar groups, the breadcrumb and the page
 * sub-tabs under the title all render from this, so a page can never sit in one section of
 * the sidebar and another of the breadcrumb.
 *
 *   Dashboard
 *   Communication   Support chats · Previous chats
 *   Operations      Pooja bookings · Events · Inventory
 *   Transactions    Overview · Donations · Tickets · Reports
 *                   (kiosk / POS / online / portal are filters inside, not pages)
 *   People          Devotees · Priests · Trustees · Staff · Accountants · Committee · Leaves · Salaries
 *   Settings        System settings · Payment methods · Card terminals · Registers · Printers ·
 *                   Kiosks · Portals · Users · Roles · QR links · Audit log
 *
 * Items marked 'deep' open a panel inside System Settings: they appear in the sidebar but
 * not as separate sub-tabs (the Settings page has its own panel list).
 */
class AdminNav
{
    /** @return array<int, array{key:string,label:string,icon:string,items:array}> */
    public static function groups(?string $role = null): array
    {
        $role ??= session('active_role', Auth::user()->role ?? null);
        $isAdmin = $role === 'Admin';
        $can = fn (string $resource) => RolePermission::can($role, $resource, 'view');
        $req = request();
        $routeIs = fn (...$p) => $req->routeIs(...$p);
        $panel = (string) $req->query('panel', '');
        $settingsPanels = ['payments', 'eft-terminal', 'printers'];

        $groups = [
            [
                'key' => 'communication', 'label' => 'Communication', 'icon' => 'bi-chat-dots',
                'items' => [
                    self::item('Support chats', 'bi-chat-dots', route('admin.dashboard', ['tab' => 'chats']), $can('chats'),
                        $routeIs('admin.dashboard') && $req->query('tab') === 'chats'),
                    self::item('Previous chats', 'bi-clock-history', route('admin.dashboard', ['tab' => 'prev_chats']), $can('chats'),
                        $routeIs('admin.dashboard') && $req->query('tab') === 'prev_chats'),
                ],
            ],
            [
                'key' => 'operations', 'label' => 'Operations', 'icon' => 'bi-calendar-event',
                'items' => [
                    self::item('Pooja bookings', 'bi-calendar-check', route('admin.bookings.index'), $can('bookings'), $routeIs('admin.bookings.*')),
                    self::item('Events', 'bi-stars', route('admin.events.index'), $can('events'), $routeIs('admin.events.*')),
                    self::item('Inventory', 'bi-box-seam', route('admin.inventory.index'), $can('inventory') && $isAdmin, $routeIs('admin.inventory.*')),
                ],
            ],
            [
                'key' => 'transactions', 'label' => 'Transactions', 'icon' => 'bi-receipt',
                'items' => [
                    self::item('Overview', 'bi-graph-up-arrow', route('admin.transactions.index'), $isAdmin,
                        $routeIs('admin.transactions.*') && $req->query('event_id') !== 'tickets'),
                    self::item('Donations', 'bi-wallet2', route('admin.donations.index'), $can('donations'), $routeIs('admin.donations.*')),
                    self::item('Tickets', 'bi-ticket-perforated',
                        $isAdmin ? route('admin.transactions.index', ['event_id' => 'tickets', 'tab' => 'ledger']) : route('admin.tickets.index'),
                        $can('tickets'),
                        $routeIs('admin.transactions.*') && $req->query('event_id') === 'tickets'),
                    self::item('Reports', 'bi-bar-chart', route('admin.reports.index'), $can('reports'), $routeIs('admin.reports.*')),
                ],
            ],
            [
                'key' => 'people', 'label' => 'People', 'icon' => 'bi-people',
                'items' => [
                    self::item('Devotees', 'bi-people', route('admin.devotees.index'), $can('devotees'), $routeIs('admin.devotees.*')),
                    self::item('Priests', 'bi-person-badge', route('admin.priests.index'), $can('priests'), $routeIs('admin.priests.*')),
                    self::item('Trustees', 'bi-person-workspace', route('admin.trustees.index'), $can('trustees'), $routeIs('admin.trustees.*')),
                    self::item('Staff', 'bi-person-lines-fill', route('admin.staff.index'), $can('staff'), $routeIs('admin.staff.*')),
                    self::item('Accountants', 'bi-calculator', route('admin.accountants.index'), $can('accountants'), $routeIs('admin.accountants.*')),
                    self::item('Committee', 'bi-diagram-3', route('admin.committee.index'), $can('committee'), $routeIs('admin.committee.*')),
                    self::item('Leaves', 'bi-calendar-x', route('admin.leaves.index'), $can('leaves'), $routeIs('admin.leaves.*')),
                    self::item('Salaries', 'bi-cash-stack', route('admin.salaries.index'), $can('salaries'), $routeIs('admin.salaries.*')),
                ],
            ],
            [
                'key' => 'settings', 'label' => 'Settings', 'icon' => 'bi-gear',
                'items' => [
                    self::item('System settings', 'bi-sliders', route('admin.settings'), $isAdmin,
                        $routeIs('admin.settings*') && !in_array($panel, $settingsPanels, true)),
                    self::item('Payment methods', 'bi-wallet2', route('admin.settings', ['panel' => 'payments']), $isAdmin,
                        $routeIs('admin.settings*') && $panel === 'payments', true),
                    self::item('Card terminals', 'bi-credit-card-2-front', route('admin.settings', ['panel' => 'eft-terminal']), $isAdmin,
                        ($routeIs('admin.settings*') && $panel === 'eft-terminal') || $routeIs('admin.eft-terminals.*'), true),
                    self::item('Registers', 'bi-display', route('admin.registers.index'), $isAdmin, $routeIs('admin.registers.*')),
                    self::item('Printers', 'bi-printer', route('admin.settings', ['panel' => 'printers']), $isAdmin,
                        $routeIs('admin.settings*') && $panel === 'printers', true),
                    self::item('Kiosks', 'bi-tablet', route('admin.kiosk-devices.index'),
                        KioskAccess::canManageRegistry(Auth::user(), $role), $routeIs('admin.kiosk-devices.*')),
                    self::item('Portals', 'bi-grid-3x3-gap', route('admin.portals.index'), $isAdmin, $routeIs('admin.portals.*')),
                    self::item('Users', 'bi-person-vcard', route('admin.users.index'), $isAdmin, $routeIs('admin.users.*')),
                    self::item('Roles', 'bi-shield-lock', route('admin.role-permissions.index'), $isAdmin, $routeIs('admin.role-permissions.*')),
                    self::item('QR links', 'bi-qr-code', route('admin.qrlinks.index'), $isAdmin, $routeIs('admin.qrlinks.*')),
                    self::item('Audit log', 'bi-journal-text', route('admin.logs.index'), $isAdmin, $routeIs('admin.logs.*')),
                ],
            ],
        ];

        foreach ($groups as &$g) {
            $g['items'] = array_values(array_filter($g['items'], fn ($i) => $i['show']));
            $g['active'] = collect($g['items'])->contains('active', true);
        }
        unset($g);

        return array_values(array_filter($groups, fn ($g) => count($g['items']) > 0));
    }

    /** Where "Dashboard" goes for this role. */
    public static function home(?string $role = null): array
    {
        $role ??= session('active_role', Auth::user()->role ?? null);
        return match ($role) {
            'Committee' => ['Dashboard', route('committee.dashboard'), request()->routeIs('committee.dashboard')],
            'Accountant' => ['Dashboard', route('accountant.dashboard'), request()->routeIs('accountant.dashboard')],
            'Event Coordinator' => ['My events', route('event-coordinator.my-events'), request()->routeIs('event-coordinator.my-events')],
            default => ['Dashboard', route('admin.dashboard'),
                request()->routeIs('admin.dashboard') && !in_array(request()->query('tab'), ['chats', 'prev_chats'], true)],
        };
    }

    /**
     * The section the current page belongs to: [group|null, item|null]. Used for the
     * breadcrumb and the sub-tabs under the page title.
     */
    public static function current(): array
    {
        foreach (self::groups() as $g) {
            foreach ($g['items'] as $i) {
                if ($i['active']) {
                    return [$g, $i];
                }
            }
        }
        return [null, null];
    }

    private static function item(string $label, string $icon, string $url, bool $show, bool $active, bool $deep = false): array
    {
        return compact('label', 'icon', 'url', 'show', 'active', 'deep');
    }
}
