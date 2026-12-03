<?php

namespace App\Services;

use App\Models\RolePermission;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Everything the Admin Dashboard shows, for one period. Money figures come from
 * TransactionReport (the same code as the Transactions page and its exports), so the
 * dashboard and the reports always agree for the same dates.
 *
 * What is deliberately NOT here any more: priest online/busy/offline/leave counts, pooja
 * counts and recent devotee sign-ups — those modules hold no data on this system, and
 * they stay one click away in the sidebar.
 */
class AdminDashboard
{
    public const DEFAULT_PRESET = 'this_month';

    /**
     * The dashboard for one financial year (FinancialYear: a start year, or 'all'). The
     * current year runs to today and is compared with the same dates last year.
     */
    public static function build(int|string|null $fy = null, ?string $role = 'Admin'): array
    {
        $fy ??= FinancialYear::current();
        if ($fy === 'all') {
            $from = TransactionReport::firstDate() ?: now()->toDateString();
            $to = now()->toDateString();
        } else {
            [$from, $to] = FinancialYear::range($fy);
        }
        $filters = ['date_from' => $from, 'date_to' => $to];
        $compare = $fy === 'all' ? $filters : $filters + ['compare' => 'last_year'];

        $stats = TransactionReport::computeStats($compare);
        $charts = TransactionReport::buildCharts($filters);
        $insights = array_slice(TransactionReport::generateInsights($stats, $charts, $compare), 0, 3);
        $terminal = TransactionReport::terminalHealth($from, $to);

        return [
            'fy' => $fy,
            'from' => $from,
            'to' => $to,
            'label' => $fy === 'all' ? 'All years' : FinancialYear::label($fy),
            'stats' => $stats,
            'charts' => $charts,
            'insights' => $insights,
            'trend' => self::trend($filters, $from, $to, 'month'),
            'owed' => self::owed(),
            'donors' => self::donors($from, $to, $stats),
            'terminal' => $terminal,
            'attention' => self::attention($from, $to, $terminal),
            'events' => self::liveEvents(),
            'recent' => TransactionReport::fetchLedgerRows([], 8),
            'activity' => self::activity(),
            'actions' => self::quickActions($role),
            'at' => now(),
        ];
    }

    /** @return array{0: ?string, 1: string, 2: string} [preset|null, from, to] */
    public static function resolvePeriod(?string $preset, ?string $from, ?string $to): array
    {
        $validDate = fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
        if ($preset === 'custom' && $validDate($from) && $validDate($to)) {
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
            return [TransactionReport::presetFor($from, $to), $from, $to];
        }
        $preset = array_key_exists((string) $preset, TransactionReport::PRESETS) ? $preset : self::DEFAULT_PRESET;
        [$from, $to] = TransactionReport::presetRange($preset);

        return [$preset, $from, $to];
    }

    /**
     * Received per bucket (stacked by payment method) for the chart. Bucket size follows
     * the period length: days up to ~a month, weeks up to ~6 months, months beyond. Empty
     * buckets are filled in so the axis reads continuously.
     */
    public static function trend(array $filters, string $from, string $to, ?string $grain = null): array
    {
        $days = Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
        $grain = $grain ?: ($days <= 31 ? 'day' : ($days <= 190 ? 'week' : 'month'));
        $report = TransactionReport::periodBreakdown($filters, $grain);
        $byKey = collect($report['rows'])->keyBy('key');

        $labels = [];
        $series = array_fill_keys($report['columns'], []);
        $owed = [];
        $cursor = Carbon::parse($from);
        $end = Carbon::parse($to);
        if ($grain === 'week') {
            $cursor->startOfWeek(Carbon::MONDAY);
        } elseif ($grain === 'month') {
            $cursor->startOfMonth();
        }
        while ($cursor <= $end) {
            $key = match ($grain) {
                'day' => $cursor->toDateString(),
                'week' => $cursor->toDateString(),
                default => $cursor->format('Y-m'),
            };
            $labels[] = match ($grain) {
                'day' => $cursor->format('j M'),
                'week' => 'w/c ' . $cursor->format('j M'),
                default => $cursor->format('M Y'),
            };
            $bucket = $byKey->get($key);
            foreach ($report['columns'] as $m) {
                $series[$m][] = round($bucket['methods'][$m] ?? 0, 2);
            }
            $owed[] = round($bucket['owed'] ?? 0, 2);
            match ($grain) {
                'day' => $cursor->addDay(),
                'week' => $cursor->addWeek(),
                default => $cursor->addMonthNoOverflow(),
            };
        }

        return [
            'grain' => $grain,
            'labels' => $labels,
            'series' => collect($series)->map(fn ($values, $m) => ['label' => TransactionReport::methodLabel($m), 'method' => $m, 'values' => $values])->values()->all(),
            'owed' => $owed,
        ];
    }

    /** Everything still owed today, whenever it was pledged (not period-bound). */
    private static function owed(): array
    {
        $total = 0.0;
        $count = 0;
        $pledged = 0.0;
        $pledgeCount = 0;
        $pending = 0.0;
        $pendingCount = 0;
        $stale = 0;
        $staleCut = now()->subDays(30)->toDateString();

        foreach (['donations', 'donations_without_logins'] as $table) {
            $base = DB::table($table);
            $total += DonationTotals::outstandingSum($base, $table);
            $count += DonationTotals::openCount($base, $table);

            $pledgeQ = DB::table($table)->whereIn('payment_status', ['Pledge', 'Partially Paid']);
            $pledged += DonationTotals::outstandingSum($pledgeQ, $table);
            $pledgeCount += DonationTotals::openCount($pledgeQ, $table);

            $pending += (float) DB::table($table)->where('payment_status', 'Pending')->sum('amount');
            $pendingCount += DB::table($table)->where('payment_status', 'Pending')->count();

            $stale += DB::table($table)->whereIn('payment_status', DonationTotals::OPEN_STATUSES)
                ->whereDate('donation_date', '<', $staleCut)->count();
        }
        $ticketPending = (float) DB::table('ticket_orders')->where('payment_status', 'Pending')->sum('total_amount');
        $ticketCount = DB::table('ticket_orders')->where('payment_status', 'Pending')->count();

        return [
            'total' => $total + $ticketPending,
            'count' => $count + $ticketCount,
            'pledged' => $pledged,
            'pledge_count' => $pledgeCount,
            'pending' => $pending + $ticketPending,
            'pending_count' => $pendingCount + $ticketCount,
            'stale_count' => $stale,
        ];
    }

    /**
     * Distinct donors who gave (received money) in the period, against the previous
     * period of the same length. A guest donor is recognised by email, else by name.
     */
    private static function donors(string $from, string $to, array $stats): array
    {
        $count = function (string $f, string $t): int {
            $guests = DB::table('donations_without_logins')
                ->whereIn('payment_status', ['Paid', 'Partially Paid'])
                ->whereDate('donation_date', '>=', $f)->whereDate('donation_date', '<=', $t)
                ->get(['email', 'donor_name'])
                ->map(fn ($r) => strtolower(trim((string) ($r->email ?: $r->donor_name))))
                ->filter()->unique()->count();
            $devotees = DB::table('donations')
                ->whereIn('payment_status', ['Paid', 'Partially Paid'])
                ->whereDate('donation_date', '>=', $f)->whereDate('donation_date', '<=', $t)
                ->distinct()->count('devotee_id');
            return $guests + $devotees;
        };

        $largest = max(
            (float) DB::table('donations_without_logins')->where('payment_status', 'Paid')->whereDate('donation_date', '>=', $from)->whereDate('donation_date', '<=', $to)->max('amount'),
            (float) DB::table('donations')->where('payment_status', 'Paid')->whereDate('donation_date', '>=', $from)->whereDate('donation_date', '<=', $to)->max('amount'),
        );

        return [
            'count' => $count($from, $to),
            'prev' => $count($stats['prev_from'], $stats['prev_to']),
            'largest' => $largest,
        ];
    }

    /** Things a person needs to act on — each row links to where it gets done. */
    private static function attention(string $from, string $to, array $health): array
    {
        $items = [];
        $tx = fn (array $q) => route('admin.transactions.index', ['fy' => 'all'] + $q);

        $bank = 0;
        $bankSum = 0.0;
        $otherPending = 0;
        foreach (['donations', 'donations_without_logins'] as $table) {
            $q = DB::table($table)->where('payment_status', 'Pending')->whereIn('payment_method', ['Bank', 'Bank Transfer']);
            $bank += (clone $q)->count();
            $bankSum += (float) (clone $q)->sum('amount');
            $otherPending += DB::table($table)->where('payment_status', 'Pending')
                ->where(fn ($w) => $w->whereNull('payment_method')->orWhereNotIn('payment_method', ['Bank', 'Bank Transfer']))->count();
        }
        if ($bank > 0) {
            $items[] = [
                'tone' => 'amber', 'icon' => 'bi-bank',
                'title' => $bank . ' bank ' . ($bank === 1 ? 'transfer' : 'transfers') . ' to confirm',
                'sub' => self::money($bankSum) . ' — check the bank statement, then mark each one Paid in the event console',
                'url' => $tx(['tab' => 'list', 'status' => 'Pending', 'payment_method' => 'Bank Transfer']),
            ];
        }
        if ($otherPending > 0) {
            $items[] = [
                'tone' => 'slate', 'icon' => 'bi-hourglass-split',
                'title' => $otherPending . ' other pending ' . ($otherPending === 1 ? 'payment' : 'payments'),
                'sub' => 'Cash or card payments recorded but not yet confirmed',
                'url' => $tx(['tab' => 'list', 'status' => 'Pending']),
            ];
        }

        $stalePledges = 0;
        $stalePledgeSum = 0.0;
        foreach (['donations', 'donations_without_logins'] as $table) {
            $q = DB::table($table)->whereIn('payment_status', ['Pledge', 'Partially Paid'])
                ->whereDate('donation_date', '<', now()->subDays(30)->toDateString());
            $stalePledges += DonationTotals::openCount($q, $table);
            $stalePledgeSum += DonationTotals::outstandingSum($q, $table);
        }
        if ($stalePledges > 0) {
            $items[] = [
                'tone' => 'violet', 'icon' => 'bi-journal-bookmark',
                'title' => $stalePledges . ' ' . ($stalePledges === 1 ? 'pledge' : 'pledges') . ' unpaid after 30 days',
                'sub' => self::money($stalePledgeSum) . ' still owed — a reminder may help',
                'url' => $tx(['tab' => 'list', 'status' => 'open', 'date_to' => now()->subDays(31)->toDateString()]),
            ];
        }

        if ($health['declined'] > 0) {
            $items[] = [
                'tone' => 'red', 'icon' => 'bi-credit-card-2-back',
                'title' => $health['declined'] . ' card ' . ($health['declined'] === 1 ? 'payment' : 'payments') . ' declined this period',
                'sub' => 'Approval rate ' . $health['rate'] . '% — check the terminal activity if this keeps rising',
                'url' => route('admin.transactions.terminals', ['date_from' => $from, 'date_to' => $to]),
            ];
        }

        $tickets = DB::table('ticket_orders')->where('payment_status', 'Pending')->count();
        if ($tickets > 0) {
            $items[] = [
                'tone' => 'blue', 'icon' => 'bi-ticket-perforated',
                'title' => $tickets . ' ticket ' . ($tickets === 1 ? 'order' : 'orders') . ' awaiting payment',
                'sub' => 'Pooja Portal orders not yet paid',
                'url' => route('admin.tickets.orders'),
            ];
        }

        if (Schema::hasTable('chat_sessions') && Schema::hasTable('chat_messages')) {
            $waiting = DB::table('chat_sessions as s')->where('s.status', 'active')
                ->whereRaw("(SELECT m.sender_type FROM chat_messages m WHERE m.session_id = s.session_id ORDER BY m.message_id DESC LIMIT 1) = 'devotee'")
                ->count();
            if ($waiting > 0) {
                $items[] = [
                    'tone' => 'teal', 'icon' => 'bi-chat-dots',
                    'title' => $waiting . ' support ' . ($waiting === 1 ? 'chat is' : 'chats are') . ' waiting for a reply',
                    'sub' => 'A devotee sent the last message',
                    'url' => route('admin.dashboard', ['tab' => 'chats']),
                ];
            }
        }

        return $items;
    }

    /**
     * Upcoming and ongoing events with what they have raised so far and what is still
     * owed — the same DonationTotals rule as each event's own console.
     */
    private static function liveEvents(): array
    {
        $events = DB::table('events')->whereIn('status', ['Upcoming', 'Ongoing'])
            ->orderByRaw('event_date IS NULL')->orderBy('event_date')->limit(5)
            ->get(['event_id', 'event_name', 'event_date', 'status', 'slug']);

        return $events->map(function ($e) {
            $received = 0.0;
            $owed = 0.0;
            $gifts = 0;
            $today = 0.0;
            foreach (['donations', 'donations_without_logins'] as $table) {
                $q = DB::table($table)->where('event_id', $e->event_id);
                $received += DonationTotals::receivedSum($q, $table);
                $owed += DonationTotals::outstandingSum($q, $table);
                $gifts += DonationTotals::receivedCount($q, $table) + DonationTotals::openCount($q, $table);
                $today += DonationTotals::receivedSum((clone $q)->whereDate('donation_date', now()->toDateString()), $table);
            }
            $pledged = $received + $owed;

            return (object) [
                'id' => $e->event_id,
                'name' => $e->event_name,
                'date' => $e->event_date ? Carbon::parse($e->event_date) : null,
                'status' => $e->status,
                'slug' => $e->slug,
                'received' => $received,
                'owed' => $owed,
                'gifts' => $gifts,
                'today' => $today,
                'collected_pct' => $pledged > 0 ? (int) round(100 * $received / $pledged) : null,
            ];
        })->all();
    }

    private static function activity(): array
    {
        if (!Schema::hasTable('audit_logs')) {
            return [];
        }
        return DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->orderByDesc('audit_logs.id')->limit(8)
            ->get(['audit_logs.action', 'audit_logs.created_at', 'users.name'])
            ->map(function ($a) {
                $text = (string) $a->action;
                $lower = strtolower($text);
                [$icon, $tone] = match (true) {
                    str_contains($lower, 'delet') || str_contains($lower, 'cancel') => ['bi-trash', 'red'],
                    str_contains($lower, 'creat') || str_contains($lower, 'add') || str_contains($lower, 'record') => ['bi-plus-lg', 'green'],
                    str_contains($lower, 'login') || str_contains($lower, 'logged') => ['bi-box-arrow-in-right', 'slate'],
                    default => ['bi-pencil', 'blue'],
                };
                return (object) ['text' => $text, 'by' => $a->name, 'at' => $a->created_at ? Carbon::parse($a->created_at) : null, 'icon' => $icon, 'tone' => $tone];
            })->all();
    }

    /** Shortcuts to the screens people open most, filtered by what the role may see. */
    private static function quickActions(?string $role): array
    {
        $can = fn (string $resource) => $role === 'Admin' || RolePermission::can($role, $resource, 'view');
        $actions = [
            ['label' => 'Year report', 'icon' => 'bi-calendar3', 'tone' => 'gold', 'url' => route('admin.reports.index', ['grain' => 'month']), 'show' => $role === 'Admin'],
            ['label' => 'Transactions', 'icon' => 'bi-receipt', 'tone' => 'blue', 'url' => route('admin.transactions.index'), 'show' => $role === 'Admin'],
            ['label' => 'Events', 'icon' => 'bi-stars', 'tone' => 'rose', 'url' => route('admin.events.index'), 'show' => $can('events')],
            ['label' => 'Donations', 'icon' => 'bi-wallet2', 'tone' => 'green', 'url' => route('admin.donations.index'), 'show' => $can('donations')],
            ['label' => 'Ticket POS', 'icon' => 'bi-ticket-perforated', 'tone' => 'violet', 'url' => route('admin.tickets.pos'), 'show' => $can('tickets')],
            ['label' => 'Card terminals', 'icon' => 'bi-credit-card-2-front', 'tone' => 'indigo', 'url' => route('admin.eft-terminals.index'), 'show' => $role === 'Admin'],
            ['label' => 'Kiosk devices', 'icon' => 'bi-tablet', 'tone' => 'teal', 'url' => route('admin.kiosk-devices.index'), 'show' => $role === 'Admin'],
            ['label' => 'QR links', 'icon' => 'bi-qr-code', 'tone' => 'amber', 'url' => route('admin.qrlinks.index'), 'show' => $role === 'Admin'],
            ['label' => 'Users', 'icon' => 'bi-person-vcard', 'tone' => 'slate', 'url' => route('admin.users.index'), 'show' => $role === 'Admin'],
            ['label' => 'Settings', 'icon' => 'bi-gear', 'tone' => 'slate', 'url' => route('admin.settings'), 'show' => $role === 'Admin'],
        ];

        return array_values(array_filter($actions, fn ($a) => $a['show']));
    }

    public static function money(float $v, int $decimals = 0): string
    {
        $currency = \App\Models\Setting::get('currency_code', 'AUD');
        return ($currency === 'AUD' ? '$' : $currency . ' ') . number_format($v, $decimals);
    }
}
