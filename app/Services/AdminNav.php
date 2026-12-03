<?php

namespace App\Services;

use App\Models\RolePermission;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/**
 * The admin navigation, defined ONCE. The sidebar and the breadcrumb both render from
 * this. Pages are never repeated in the top bar: the sidebar is the only menu, and a page's
 * own tabs are views of that one page (e.g. Insights / All transactions), not other pages.
 *
 *   Dashboard
 *   Operations      Pooja bookings · Events · Inventory
 *   Finance         Overview · Donations · Tickets · Reports · Xero
 *                   (event / general / kiosk / POS / online are filters inside, not pages;
 *                   every Finance page is for the financial year picked in the top bar)
 *   Organisation    Temple members · Committee · Sub-committees · Trustees
 *   People          Devotees · Priests · Staff · Accountants · Leaves · Salaries
 *   Communication   Support chats · Previous chats · Email groups
 *   Settings        System settings · Payment methods · Card terminals · Printers ·
 *                   Registers · Kiosks · Portals · Users · Roles · QR links · Audit log
 *
 * Items marked 'deep' open a panel inside System Settings. A group marked 'single' is one
 * page and shows as a plain link rather than a folder.
 */
class AdminNav
{
    /** @return array<int, array{key:string,label:string,icon:string,single:bool,active:bool,items:array}> */
    public static function groups(?string $role = null): array
    {
        $role ??= session('active_role', Auth::user()->role ?? null);
        $isAdmin = $role === 'Admin';
        $isBoard = $isAdmin || $role === 'Committee';
        $can = fn (string $resource) => RolePermission::can($role, $resource, 'view');
        $req = request();
        $routeIs = fn (...$p) => $req->routeIs(...$p);
        $panel = (string) $req->query('panel', '');
        $settingsPanels = ['payments', 'eft-terminal', 'printers'];

        $groups = [
            [
                'key' => 'operations', 'label' => 'Operations', 'icon' => 'bi-calendar-event',
                'items' => [
                    self::item('Pooja bookings', 'bi-calendar-check', route('admin.bookings.index'), $can('bookings'), $routeIs('admin.bookings.*')),
                    self::item('Slots & blocks', 'bi-calendar2-range', self::url('admin.booking-slots.index'), $can('bookings') && in_array($role, ['Admin', 'Committee'], true), $routeIs('admin.booking-slots.*')),
                    self::item('Events', 'bi-stars', route('admin.events.index'), $can('events'), $routeIs('admin.events.*')),
                    self::item('Inventory', 'bi-box-seam', route('admin.inventory.index'), $can('inventory') && $isAdmin, $routeIs('admin.inventory.*')),
                ],
            ],
            [
                'key' => 'finance', 'label' => 'Finance', 'icon' => 'bi-bank',
                'items' => [
                    self::item('Overview', 'bi-graph-up-arrow', route('admin.transactions.index'), $isAdmin, $routeIs('admin.transactions.index')),
                    self::item('Donations', 'bi-wallet2', route('admin.donations.index'), $can('donations'), $routeIs('admin.donations.*')),
                    self::item('Tickets', 'bi-ticket-perforated',
                        $isAdmin ? self::url('admin.transactions.tickets') : route('admin.tickets.index'),
                        $can('tickets'), $routeIs('admin.transactions.tickets', 'admin.tickets.index')),
                    self::item('Reports', 'bi-bar-chart', route('admin.reports.index'), $can('reports'), $routeIs('admin.reports.*')),
                    self::item('Xero', 'bi-journal-arrow-up', self::url('admin.xero.index'), $isAdmin, $routeIs('admin.xero.*')),
                ],
            ],
            [
                'key' => 'organisation', 'label' => 'Organisation', 'icon' => 'bi-diagram-3',
                'items' => [
                    self::item('Temple members', 'bi-person-vcard', self::url('admin.members.index'), $isBoard, $routeIs('admin.members.*')),
                    self::item('Committee', 'bi-people-fill', route('admin.committee.index'), $isBoard || $can('committee'), $routeIs('admin.committee.*')),
                    self::item('Sub-committees', 'bi-diagram-2', self::url('admin.subcommittees.index'), $isBoard, $routeIs('admin.subcommittees.*')),
                    self::item('Trustees', 'bi-person-workspace', route('admin.trustees.index'), $can('trustees'), $routeIs('admin.trustees.*')),
                ],
            ],
            [
                'key' => 'people', 'label' => 'People', 'icon' => 'bi-people',
                'items' => [
                    self::item('Devotees', 'bi-people', route('admin.devotees.index'), $can('devotees'), $routeIs('admin.devotees.*')),
                    self::item('Priests', 'bi-person-badge', route('admin.priests.index'), $can('priests'), $routeIs('admin.priests.*')),
                    self::item('Staff', 'bi-person-lines-fill', route('admin.staff.index'), $can('staff'), $routeIs('admin.staff.*')),
                    self::item('Accountants', 'bi-calculator', route('admin.accountants.index'), $can('accountants'), $routeIs('admin.accountants.*')),
                    self::item('Leaves', 'bi-calendar-x', route('admin.leaves.index'), $can('leaves'), $routeIs('admin.leaves.*')),
                    self::item('Salaries', 'bi-cash-stack', route('admin.salaries.index'), $can('salaries'), $routeIs('admin.salaries.*')),
                ],
            ],
            [
                'key' => 'communication', 'label' => 'Communication', 'icon' => 'bi-chat-dots',
                'items' => [
                    self::item('Support chats', 'bi-chat-dots', route('admin.dashboard', ['tab' => 'chats']), $can('chats'),
                        $routeIs('admin.dashboard') && $req->query('tab') === 'chats'),
                    self::item('Previous chats', 'bi-clock-history', route('admin.dashboard', ['tab' => 'prev_chats']), $can('chats'),
                        $routeIs('admin.dashboard') && $req->query('tab') === 'prev_chats'),
                    self::item('Email groups', 'bi-envelope-paper', self::url('admin.email-groups.index'), $isBoard, $routeIs('admin.email-groups.*')),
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
                        ($routeIs('admin.settings*') && $panel === 'eft-terminal') || $routeIs('admin.eft-terminals.*', 'admin.transactions.terminals'), true),
                    self::item('Printers', 'bi-printer', route('admin.settings', ['panel' => 'printers']), $isAdmin,
                        $routeIs('admin.settings*') && $panel === 'printers', true),
                    self::item('Registers', 'bi-display', route('admin.registers.index'), $isAdmin, $routeIs('admin.registers.*')),
                    self::item('Kiosks', 'bi-tablet', route('admin.kiosk-devices.index'),
                        KioskAccess::canManageRegistry(Auth::user(), $role), $routeIs('admin.kiosk-devices.*')),
                    self::item('Portals', 'bi-grid-3x3-gap', route('admin.portals.index'), $isAdmin, $routeIs('admin.portals.*')),
                    self::item('Users', 'bi-person-gear', route('admin.users.index'), $isAdmin, $routeIs('admin.users.*')),
                    self::item('Roles', 'bi-shield-lock', route('admin.role-permissions.index'), $isAdmin, $routeIs('admin.role-permissions.*')),
                    self::item('QR links', 'bi-qr-code', route('admin.qrlinks.index'), $isAdmin, $routeIs('admin.qrlinks.*')),
                    self::item('Audit log', 'bi-journal-text', route('admin.logs.index'), $isAdmin, $routeIs('admin.logs.*')),
                ],
            ],
        ];

        foreach ($groups as &$g) {
            $g['items'] = array_values(array_filter($g['items'], fn ($i) => $i['show'] && $i['url']));
            $g['single'] ??= false;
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

    /** The section the current page belongs to: [group|null, item|null] — for the breadcrumb. */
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

    /** A named route's URL, or null while that module isn't installed (the item is hidden). */
    private static function url(string $name, array $params = []): ?string
    {
        return Route::has($name) ? route($name, $params) : null;
    }

    private static function item(string $label, string $icon, ?string $url, bool $show, bool $active, bool $deep = false): array
    {
        return compact('label', 'icon', 'url', 'show', 'active', 'deep');
    }
}
