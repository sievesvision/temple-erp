<?php

namespace App\Services;

use App\Models\LinklyTransaction;
use App\Models\SciTransaction;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The ONE place the organisation-wide revenue figures are calculated — the Transactions
 * page (OrganisationReportController), its Excel/PDF exports, its Period Report and the
 * Admin Dashboard all read from here, so a total can never differ between two screens.
 *
 * Revenue is counted ONLY from the donation/order tables (a successful card payment
 * already becomes a Paid row there); the EFT/SCI gateway ledger is terminal health, never
 * summed into revenue. "Received" / "outstanding" follow App\Services\DonationTotals.
 *
 * Filters (all optional): event_id (numeric id | 'events' = any event | 'general' = no
 * event, donations only | 'donations' = every donation, no tickets | 'tickets' = ticket
 * orders only), channel (a TransactionChannel
 * value | 'unknown'), payment_method, status, operator_id, date_from, date_to (Y-m-d).
 */
class TransactionReport
{
    /** @var array<string, array{date: string, event: bool, operator: ?string, label: string}> */
    public const REVENUE_TABLES = [
        'donations' => ['date' => 'donation_date', 'event' => true, 'operator' => null, 'label' => 'Devotee Donation'],
        'donations_without_logins' => ['date' => 'donation_date', 'event' => true, 'operator' => null, 'label' => 'Guest Donation'],
        'ticket_orders' => ['date' => 'order_date', 'event' => false, 'operator' => 'sold_by', 'label' => 'Ticket Order'],
    ];

    public const STATUSES = ['Paid', 'Partially Paid', 'Pending', 'Pledge', 'Cancelled'];

    /** Transaction types (the "Type" filter and the by-type breakdown). */
    public const TYPES = ['events' => 'Event donations', 'general' => 'General donations', 'tickets' => 'Tickets'];

    /** Period presets offered on the Dashboard and the Transactions page. */
    public const PRESETS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        'this_week' => 'This week',
        'last_week' => 'Last week',
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'last_30' => 'Last 30 days',
        'this_fy' => 'This financial year',
        'last_fy' => 'Last financial year',
    ];

    /** Report method columns, in display order; anything else lands in "Other". */
    public const METHOD_COLUMNS = ['Cash', 'EFT Terminal', 'Bank Transfer', 'Stripe', 'Cheque'];

    /**
     * A preset's date range. Weeks start Monday; the financial year is the Australian one
     * (1 July – 30 June).
     *
     * @return array{0: string, 1: string} [Y-m-d from, Y-m-d to]
     */
    public static function presetRange(string $preset, ?Carbon $today = null): ?array
    {
        $t = ($today ?? now())->copy()->startOfDay();
        $fyStart = $t->month >= 7 ? $t->copy()->setDate($t->year, 7, 1) : $t->copy()->setDate($t->year - 1, 7, 1);

        $range = match ($preset) {
            'today' => [$t, $t],
            'yesterday' => [$t->copy()->subDay(), $t->copy()->subDay()],
            'this_week' => [$t->copy()->startOfWeek(Carbon::MONDAY), $t],
            'last_week' => [$t->copy()->startOfWeek(Carbon::MONDAY)->subWeek(), $t->copy()->startOfWeek(Carbon::MONDAY)->subDay()],
            'this_month' => [$t->copy()->startOfMonth(), $t],
            'last_month' => [$t->copy()->subMonthNoOverflow()->startOfMonth(), $t->copy()->subMonthNoOverflow()->endOfMonth()],
            'last_30' => [$t->copy()->subDays(29), $t],
            'this_fy' => [$fyStart, $t],
            'last_fy' => [$fyStart->copy()->subYear(), $fyStart->copy()->subDay()],
            default => null,
        };

        return $range ? [$range[0]->toDateString(), $range[1]->toDateString()] : null;
    }

    /** Which preset (if any) a from/to pair is exactly — so the matching chip lights up. */
    public static function presetFor(?string $from, ?string $to): ?string
    {
        if (!$from || !$to) {
            return null;
        }
        foreach (array_keys(self::PRESETS) as $preset) {
            if (self::presetRange($preset) === [$from, $to]) {
                return $preset;
            }
        }
        return null;
    }

    public static function normaliseMethod(?string $method): string
    {
        $method = trim((string) $method);
        if (in_array($method, ['Bank', 'Bank Transfer'], true)) {
            return 'Bank Transfer';
        }
        return in_array($method, self::METHOD_COLUMNS, true) ? $method : 'Other';
    }

    public static function methodLabel(string $method): string
    {
        return match ($method) {
            'EFT Terminal' => 'EFT / card',
            'Stripe' => 'Online card',
            default => $method,
        };
    }

    /**
     * One table's filtered query builder — common filters only (channel/payment_method/
     * status/date range/source); operator is applied here too, excluding tables that
     * never attribute one rather than silently ignoring the filter.
     */
    public static function filteredQuery(string $table, array $meta, array $filters)
    {
        $query = DB::table($table);

        if (!empty($filters['channel'])) {
            if ($filters['channel'] === 'unknown') {
                $query->whereNull('source_channel');
            } else {
                $query->where('source_channel', $filters['channel']);
            }
        }
        if (!empty($filters['payment_method'])) {
            $pm = $filters['payment_method'];
            // "Bank Transfer" is the canonical label shown in the UI; donations/guest
            // donations store the guest-side form's own "Bank" for the same method.
            if ($pm === 'Bank Transfer') {
                $query->whereIn('payment_method', ['Bank Transfer', 'Bank']);
            } else {
                $query->where('payment_method', $pm);
            }
        }
        if (!empty($filters['status'])) {
            // 'open' = anything still owed: Pending, Pledge or Partially Paid.
            $filters['status'] === 'open'
                ? $query->whereIn('payment_status', DonationTotals::OPEN_STATUSES)
                : $query->where('payment_status', $filters['status']);
        }
        if (!empty($filters['date_from'])) {
            $query->whereDate($meta['date'], '>=', $filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $query->whereDate($meta['date'], '<=', $filters['date_to']);
        }

        $source = $filters['event_id'] ?? null;
        if ($meta['event']) {
            if ($source === 'tickets') {
                // "tickets" as a source only ever means the ticket_orders table.
                $query->whereRaw('1 = 0');
            } elseif ($source === 'donations') {
                // every donation, event or general
            } elseif ($source === 'events') {
                $query->whereNotNull('event_id');
            } elseif ($source === 'general') {
                $query->whereNull('event_id');
            } elseif (!empty($source)) {
                $query->where('event_id', (int) $source);
            }
        } elseif (!empty($source) && $source !== 'tickets') {
            // A specific event / any event / general fund — ticket orders are never
            // event-scoped, so nothing here belongs to it.
            $query->whereRaw('1 = 0');
        }

        if (!empty($filters['operator_id'])) {
            if ($meta['operator']) {
                $query->where($meta['operator'], (int) $filters['operator_id']);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        return $query;
    }

    private static function amountCol(string $table): string
    {
        return $table === 'ticket_orders' ? 'total_amount' : 'amount';
    }

    /** The comparison window: the selected range, or the last 30 days when none. */
    public static function window(array $filters): array
    {
        $to = !empty($filters['date_to']) ? Carbon::parse($filters['date_to']) : now()->startOfDay();
        $from = !empty($filters['date_from']) ? Carbon::parse($filters['date_from']) : now()->startOfDay()->subDays(29);
        $days = max(1, (int) round($from->diffInDays($to)) + 1);

        return [$from, $to, $days];
    }

    public static function computeStats(array $filters): array
    {
        $totalPaid = 0.0;
        $paidCount = 0;
        $pendingAmount = 0.0;
        $pendingCount = 0;
        $cancelledCount = 0;
        $totalCount = 0;

        foreach (self::REVENUE_TABLES as $table => $meta) {
            $base = self::filteredQuery($table, $meta, $filters);
            $totalCount += (clone $base)->count();

            // received = Paid + the received part of Partially Paid; pending = Pending +
            // Pledge + Partially Paid's outstanding (DonationTotals — tickets have no
            // ledger, so they stay plain Paid/Pending).
            $amountCol = self::amountCol($table);
            $totalPaid += DonationTotals::receivedSum($base, $table, $amountCol);
            $paidCount += DonationTotals::receivedCount($base, $table);

            $pendingAmount += DonationTotals::outstandingSum($base, $table, $amountCol);
            $pendingCount += DonationTotals::openCount($base, $table);

            $cancelledCount += (clone $base)->where('payment_status', 'Cancelled')->count();
        }

        // Previous-period comparison: the same number of days immediately before the
        // selected range (or the last 30 days when no range was chosen).
        // With compare=last_year (a financial year), the same dates one year earlier.
        [$from, $to, $days] = self::window($filters);
        if (($filters['compare'] ?? null) === 'last_year') {
            $prevFrom = $from->copy()->subYearNoOverflow();
            $prevTo = $to->copy()->subYearNoOverflow();
        } else {
            $prevTo = $from->copy()->subDay();
            $prevFrom = $prevTo->copy()->subDays($days - 1);
        }

        $prevFilters = $filters;
        $prevFilters['date_from'] = $prevFrom->toDateString();
        $prevFilters['date_to'] = $prevTo->toDateString();
        $prevPaid = 0.0;
        $prevCount = 0;
        foreach (self::REVENUE_TABLES as $table => $meta) {
            $prevBase = self::filteredQuery($table, $meta, $prevFilters);
            $prevPaid += DonationTotals::receivedSum($prevBase, $table, self::amountCol($table));
            $prevCount += DonationTotals::receivedCount($prevBase, $table);
        }

        $changePct = $prevPaid > 0 ? round((($totalPaid - $prevPaid) / $prevPaid) * 100, 1) : null;

        return [
            'total_paid' => $totalPaid,
            'paid_count' => $paidCount,
            'pending_amount' => $pendingAmount,
            'pending_count' => $pendingCount,
            'cancelled_count' => $cancelledCount,
            'total_count' => $totalCount,
            'average_txn' => $paidCount > 0 ? $totalPaid / $paidCount : 0.0,
            'prev_period_paid' => $prevPaid,
            'prev_period_count' => $prevCount,
            'change_pct' => $changePct,
            'window_days' => $days,
            'window_from' => $from->toDateString(),
            'window_to' => $to->toDateString(),
            'prev_from' => $prevFrom->toDateString(),
            'prev_to' => $prevTo->toDateString(),
        ];
    }

    public static function buildCharts(array $filters): array
    {
        // Revenue trend — one bucket per day across the selected (or default 30-day) window.
        [$from, $to] = self::window($filters);
        $days = min(180, max(1, (int) round($from->diffInDays($to)) + 1)); // cap the chart at 180 points

        $dailyTotals = collect(range(0, $days - 1))->mapWithKeys(fn ($i) => [$from->copy()->addDays($i)->toDateString() => 0.0]);
        foreach (self::REVENUE_TABLES as $table => $meta) {
            $amountCol = self::amountCol($table);
            $rows = self::filteredQuery($table, $meta, $filters)
                ->where('payment_status', 'Paid')
                ->selectRaw("DATE({$meta['date']}) as d, SUM({$amountCol}) as total")
                ->groupBy('d')->get();
            foreach ($rows as $row) {
                if (isset($dailyTotals[$row->d])) {
                    $dailyTotals[$row->d] += (float) $row->total;
                }
            }
            foreach (DonationTotals::partialReceivedGroupedBy(self::filteredQuery($table, $meta, $filters), $table, "DATE({$meta['date']})") as $d => $total) {
                if (isset($dailyTotals[$d])) {
                    $dailyTotals[$d] += $total;
                }
            }
        }

        // Breakdown by channel / payment method / status / source — merged across all 3 tables.
        $byChannel = [];
        $byMethod = [];
        $byStatus = [];
        $byEvent = [];

        foreach (self::REVENUE_TABLES as $table => $meta) {
            $amountCol = self::amountCol($table);

            foreach (self::filteredQuery($table, $meta, $filters)->where('payment_status', 'Paid')
                ->selectRaw("COALESCE(source_channel, 'unknown') as k, SUM({$amountCol}) as total")
                ->groupBy('k')->get() as $row) {
                $byChannel[$row->k] = ($byChannel[$row->k] ?? 0) + (float) $row->total;
            }
            foreach (DonationTotals::partialReceivedGroupedBy(self::filteredQuery($table, $meta, $filters), $table, "COALESCE(source_channel, 'unknown')") as $k => $total) {
                $byChannel[$k] = ($byChannel[$k] ?? 0) + $total;
            }

            // Payment method: donations explode from the real donation_payments ledger (a
            // pledge paid across several methods divides correctly instead of 'Split').
            if ($table === 'ticket_orders') {
                foreach (self::filteredQuery($table, $meta, $filters)->where('payment_status', 'Paid')
                    ->selectRaw("payment_method as k, SUM({$amountCol}) as total")
                    ->groupBy('k')->get() as $row) {
                    $label = in_array($row->k, ['Bank', 'Bank Transfer'], true) ? 'Bank Transfer' : $row->k;
                    $byMethod[$label] = ($byMethod[$label] ?? 0) + (float) $row->total;
                }
            } else {
                foreach (DonationTotals::ledgerByMethod(self::filteredQuery($table, $meta, $filters), $table, ['Paid', 'Partially Paid']) as $k => $total) {
                    $label = in_array($k, ['Bank', 'Bank Transfer'], true) ? 'Bank Transfer' : $k;
                    $byMethod[$label] = ($byMethod[$label] ?? 0) + (float) $total;
                }
            }

            foreach (self::filteredQuery($table, $meta, $filters)
                ->selectRaw('payment_status as k, COUNT(*) as total')
                ->groupBy('k')->get() as $row) {
                $byStatus[$row->k] = ($byStatus[$row->k] ?? 0) + (int) $row->total;
            }

            if ($meta['event']) {
                foreach (self::filteredQuery($table, $meta, $filters)->where('payment_status', 'Paid')
                    ->selectRaw("COALESCE(event_id, 'general') as k, SUM({$amountCol}) as total")
                    ->groupBy('k')->get() as $row) {
                    $byEvent[$row->k] = ($byEvent[$row->k] ?? 0) + (float) $row->total;
                }
                foreach (DonationTotals::partialReceivedGroupedBy(self::filteredQuery($table, $meta, $filters), $table, "COALESCE(event_id, 'general')") as $k => $total) {
                    $byEvent[$k] = ($byEvent[$k] ?? 0) + $total;
                }
            } else {
                $ticketsTotal = (float) self::filteredQuery($table, $meta, $filters)->where('payment_status', 'Paid')->sum($amountCol);
                if ($ticketsTotal > 0) {
                    $byEvent['tickets'] = ($byEvent['tickets'] ?? 0) + $ticketsTotal;
                }
            }
        }

        $eventNames = DB::table('events')->whereIn('event_id', array_filter(array_keys($byEvent), 'is_numeric'))
            ->pluck('event_name', 'event_id');
        $topSources = collect($byEvent)->filter(fn ($total) => $total > 0.004)->map(fn ($total, $key) => [
            'key' => (string) $key,
            'label' => match ((string) $key) {
                'tickets' => 'Pooja Portal (Tickets)',
                'general' => 'General donations',
                default => $eventNames[$key] ?? "Event #{$key}",
            },
            'total' => $total,
        ])->sortByDesc('total')->take(6)->values();

        // Money by type: event donations / general donations / tickets (always all three,
        // so a chart or a list keeps its shape when one is zero).
        $byType = ['events' => 0.0, 'general' => 0.0, 'tickets' => 0.0];
        foreach ($byEvent as $key => $total) {
            $byType[is_numeric($key) ? 'events' : (string) $key] += $total;
        }

        return [
            'by_type' => collect(self::TYPES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'total' => $byType[$key] ?? 0.0])->values(),
            'trend_labels' => $dailyTotals->keys()->map(fn ($d) => Carbon::parse($d)->format('d M'))->values(),
            'trend_values' => $dailyTotals->values(),
            'by_channel' => collect($byChannel)->filter(fn ($v) => $v > 0.004)->map(fn ($v, $k) => ['key' => (string) $k, 'label' => TransactionChannel::label($k === 'unknown' ? null : $k), 'total' => $v])->sortByDesc('total')->values(),
            'by_method' => collect($byMethod)->filter(fn ($v) => $v > 0.004)->map(fn ($v, $k) => ['label' => $k, 'total' => $v])->sortByDesc('total')->values(),
            'by_status' => collect($byStatus)->map(fn ($v, $k) => ['label' => $k, 'total' => $v])->values(),
            'top_sources' => $topSources,
        ];
    }

    /**
     * The Period Report: received money (and what is still owed) grouped by day, week or
     * month, split by the method each payment actually came in by. Every row is bucketed
     * by its own donation/order date — the same date every other filter and total uses —
     * so the report's grand total always equals computeStats()'s total_paid for the same
     * filters. Only periods with activity are listed.
     *
     * @param string $grain day|week|month
     */
    public static function periodBreakdown(array $filters, string $grain = 'month'): array
    {
        $grain = in_array($grain, ['day', 'week', 'month'], true) ? $grain : 'month';
        $buckets = [];
        $methodTotals = array_fill_keys([...self::METHOD_COLUMNS, 'Other'], 0.0);

        $bucketFor = function (Carbon $d) use ($grain): array {
            return match ($grain) {
                'day' => [$d->toDateString(), $d->format('D j M Y'), $d->copy(), $d->copy()],
                'week' => (function () use ($d) {
                    $s = $d->copy()->startOfWeek(Carbon::MONDAY);
                    $e = $s->copy()->addDays(6);
                    return [$s->toDateString(), $s->format('j M') . ' – ' . $e->format('j M Y'), $s, $e];
                })(),
                default => [$d->format('Y-m'), $d->format('F Y'), $d->copy()->startOfMonth(), $d->copy()->endOfMonth()],
            };
        };
        $touch = function (string $key, string $label, Carbon $start, Carbon $end) use (&$buckets) {
            $buckets[$key] ??= [
                'key' => $key, 'label' => $label, 'from' => $start->toDateString(), 'to' => $end->toDateString(),
                'received' => 0.0, 'count' => 0, 'owed' => 0.0, 'owed_count' => 0,
                'methods' => array_fill_keys([...self::METHOD_COLUMNS, 'Other'], 0.0),
            ];
        };

        foreach (self::REVENUE_TABLES as $table => $meta) {
            $amountCol = self::amountCol($table);
            $rows = self::filteredQuery($table, $meta, $filters)
                ->whereIn('payment_status', ['Paid', 'Partially Paid', 'Pending', 'Pledge'])
                ->get(['id', $meta['date'] . ' as d', $amountCol . ' as amount', 'payment_status', 'payment_method']);
            if ($rows->isEmpty()) {
                continue;
            }

            // Donations: attach their Completed ledger payments so receivedByMethod() /
            // received() / outstanding() apply the exact DonationTotals rule.
            if ($table !== 'ticket_orders') {
                $payments = DB::table('donation_payments')
                    ->where('donation_type', $table === 'donations' ? 'devotee' : 'guest')
                    ->whereIn('donation_id', $rows->pluck('id'))
                    ->where('payment_status', 'Completed')
                    ->get(['donation_id', 'amount', 'payment_method', 'payment_status'])
                    ->groupBy('donation_id');
                foreach ($rows as $row) {
                    $row->payments = $payments->get($row->id, collect())->all();
                }
                DonationTotals::annotate($rows, $table === 'donations' ? 'devotee' : 'guest');
            }

            foreach ($rows as $row) {
                if (!$row->d) {
                    continue;
                }
                [$key, $label, $start, $end] = $bucketFor(Carbon::parse($row->d));

                if ($table === 'ticket_orders') {
                    $byMethod = $row->payment_status === 'Paid' ? [(string) $row->payment_method => (float) $row->amount] : [];
                    $owed = $row->payment_status === 'Pending' ? (float) $row->amount : 0.0;
                } else {
                    $byMethod = DonationTotals::receivedByMethod($row);
                    $owed = DonationTotals::isOpen($row) ? DonationTotals::outstanding($row) : 0.0;
                }
                $received = array_sum($byMethod);
                if ($received <= 0.004 && $owed <= 0.004) {
                    continue;
                }

                $touch($key, $label, $start, $end);
                if ($received > 0.004) {
                    $buckets[$key]['received'] += $received;
                    $buckets[$key]['count']++;
                    foreach ($byMethod as $m => $amt) {
                        $col = self::normaliseMethod($m);
                        $buckets[$key]['methods'][$col] += $amt;
                        $methodTotals[$col] += $amt;
                    }
                }
                if ($owed > 0.004) {
                    $buckets[$key]['owed'] += $owed;
                    $buckets[$key]['owed_count']++;
                }
            }
        }

        ksort($buckets);
        $columns = array_values(array_filter(array_keys($methodTotals), fn ($m) => $methodTotals[$m] > 0.004));

        return [
            'grain' => $grain,
            'rows' => array_values($buckets),
            'columns' => $columns,
            'totals' => [
                'received' => array_sum(array_column($buckets, 'received')),
                'count' => array_sum(array_column($buckets, 'count')),
                'owed' => array_sum(array_column($buckets, 'owed')),
                'owed_count' => array_sum(array_column($buckets, 'owed_count')),
                'methods' => $methodTotals,
            ],
        ];
    }

    /**
     * Deterministic, explainable callouts — every number is a plain comparison of the
     * stats/charts above (period-over-period %, share-of-total, a rate threshold).
     */
    public static function generateInsights(array $stats, array $charts, array $filters): array
    {
        $insights = [];

        if ($stats['change_pct'] !== null) {
            $up = $stats['change_pct'] >= 0;
            $insights[] = [
                'tone' => $up ? 'positive' : 'warning',
                'icon' => $up ? 'bi-graph-up-arrow' : 'bi-graph-down-arrow',
                'title' => ($up ? 'Revenue is up ' : 'Revenue is down ') . abs($stats['change_pct']) . '%',
                'body' => (($filters['compare'] ?? null) === 'last_year' ? 'Compared to the same dates last year (' : 'Compared to the previous ' . $stats['window_days'] . '-day period (')
                    . Carbon::parse($stats['prev_from'])->format('d M')
                    . ' – ' . Carbon::parse($stats['prev_to'])->format('d M Y') . ').',
            ];
        }

        $methodTotal = collect($charts['by_method'])->sum('total');
        $topMethod = collect($charts['by_method'])->sortByDesc('total')->first();
        if ($topMethod && $methodTotal > 0) {
            $share = round(($topMethod['total'] / $methodTotal) * 100);
            if ($share >= 50) {
                $insights[] = [
                    'tone' => 'info',
                    'icon' => 'bi-pie-chart-fill',
                    'title' => $topMethod['label'] . ' leads at ' . $share . '% of revenue',
                    'body' => 'The dominant payment method in this view — worth keeping that terminal/process well-staffed during busy periods.',
                ];
            }
        }

        $knownChannelTotal = collect($charts['by_channel'])->where('label', '!=', 'Unknown')->sum('total');
        $unknownTotal = collect($charts['by_channel'])->firstWhere('label', 'Unknown')['total'] ?? 0;
        $grandTotal = $knownChannelTotal + $unknownTotal;
        if ($unknownTotal > 0 && $grandTotal > 0 && round(($unknownTotal / $grandTotal) * 100) >= 30) {
            $insights[] = [
                'tone' => 'info',
                'icon' => 'bi-question-circle-fill',
                'title' => round(($unknownTotal / $grandTotal) * 100) . '% of revenue has no recorded channel',
                'body' => 'These are payments recorded before channel tracking existed — new transactions are tagged automatically (Portal, POS, Register, Kiosk, Staff Counter or Public).',
            ];
        } elseif ($knownChannelTotal > 0) {
            $topChannel = collect($charts['by_channel'])->where('label', '!=', 'Unknown')->sortByDesc('total')->first();
            if ($topChannel) {
                $insights[] = [
                    'tone' => 'positive',
                    'icon' => 'bi-shop',
                    'title' => $topChannel['label'] . ' is the busiest channel',
                    'body' => 'Responsible for ' . round(($topChannel['total'] / $grandTotal) * 100) . '% of tracked revenue in this view.',
                ];
            }
        }

        $pendingShare = $stats['total_count'] > 0 ? round(($stats['pending_count'] / $stats['total_count']) * 100) : 0;
        if ($stats['pending_count'] > 0 && $pendingShare >= 15) {
            $insights[] = [
                'tone' => 'warning',
                'icon' => 'bi-hourglass-split',
                'title' => $stats['pending_count'] . ' payments (' . $pendingShare . '%) are still owed',
                'body' => 'Pledges and bank transfers awaiting payment or confirmation — record them from the event console or the POS Pending Transactions list.',
            ];
        }

        if (empty($filters['event_id']) && $charts['top_sources']->isNotEmpty()) {
            $leader = $charts['top_sources']->first();
            $runnerUp = $charts['top_sources']->skip(1)->first();
            if ($runnerUp && $runnerUp['total'] > 0) {
                $multiple = round($leader['total'] / $runnerUp['total'], 1);
                if ($multiple >= 1.3) {
                    $insights[] = [
                        'tone' => 'info',
                        'icon' => 'bi-trophy-fill',
                        'title' => $leader['label'] . ' is pacing ahead',
                        'body' => 'Raising ' . $multiple . '× the revenue of the next-best source (' . $runnerUp['label'] . ') in this view.',
                    ];
                }
            }
        }

        if (empty($insights)) {
            $insights[] = [
                'tone' => 'info',
                'icon' => 'bi-info-circle-fill',
                'title' => 'Not enough data yet for a trend callout',
                'body' => 'Insights appear here once there is enough paid activity in the selected filters to compare against.',
            ];
        }

        return $insights;
    }

    /**
     * $limit caps both the per-table fetch and the final combined set — null (used by the
     * exports, which need the complete filtered set) removes both caps.
     */
    public static function fetchLedgerRows(array $filters, ?int $limit = 300): Collection
    {
        $rows = collect();
        foreach (self::REVENUE_TABLES as $table => $meta) {
            $amountCol = self::amountCol($table);
            $nameCol = $table === 'ticket_orders' ? 'customer_name' : ($table === 'donations' ? null : 'donor_name');

            $query = self::filteredQuery($table, $meta, $filters)->orderByDesc('created_at');
            if ($limit !== null) {
                $query->limit($limit);
            }
            foreach ($query->get() as $r) {
                $rows->push((object) [
                    'id' => $r->id,
                    'table' => $table,
                    'created_at' => Carbon::parse($r->created_at),
                    'type' => $meta['label'],
                    'event_id' => $meta['event'] ? ($r->event_id ?? null) : null,
                    'is_tickets' => !$meta['event'],
                    'donor' => $nameCol ? ($r->{$nameCol} ?? null) : null,
                    'amount' => (float) $r->{$amountCol},
                    'payment_method' => in_array($r->payment_method, ['Bank', 'Bank Transfer'], true) ? 'Bank Transfer' : $r->payment_method,
                    'status' => $r->payment_status,
                    'channel' => $r->source_channel ?? null,
                    'operator_id' => $meta['operator'] ? ($r->{$meta['operator']} ?? null) : null,
                    'devotee_id' => $table === 'donations' ? ($r->devotee_id ?? null) : null,
                ]);
            }
        }

        $eventNames = DB::table('events')->pluck('event_name', 'event_id');
        $operatorNames = DB::table('users')->pluck('name', 'id');

        // Devotee donations carry a devotee id, not a name.
        $devoteeIds = $rows->where('table', 'donations')->pluck('devotee_id')->filter()->unique();
        $devoteeNames = $devoteeIds->isEmpty() ? collect() : DB::table('devotees')
            ->join('users', 'users.id', '=', 'devotees.user_id')
            ->whereIn('devotees.devotee_id', $devoteeIds)->pluck('users.name', 'devotees.devotee_id');
        $rows->each(function ($row) use ($devoteeNames) {
            if ($row->table === 'donations' && !$row->donor) {
                $row->donor = $devoteeNames[$row->devotee_id] ?? null;
            }
        });

        $sorted = $rows->sortByDesc('created_at');
        if ($limit !== null) {
            $sorted = $sorted->take($limit);
        }

        return $sorted->values()->map(function ($row) use ($eventNames, $operatorNames) {
            $row->type_key = $row->is_tickets ? 'tickets' : ($row->event_id ? 'events' : 'general');
            $row->source_label = $row->is_tickets ? 'Pooja Portal (Tickets)' : ($row->event_id ? ($eventNames[$row->event_id] ?? 'Event #' . $row->event_id) : 'General Fund');
            $row->channel_label = TransactionChannel::label($row->channel);
            $row->operator_name = $row->operator_id ? ($operatorNames[$row->operator_id] ?? null) : null;
            return $row;
        });
    }

    public static function fetchGatewayActivity(array $filters, ?string $providerFilter, ?int $limit = 150): Collection
    {
        $applyCommonFilters = function ($query) use ($filters) {
            $source = $filters['event_id'] ?? null;
            if ($source === 'tickets' || $source === 'general') {
                $query->whereNull('event_id');
            } elseif ($source === 'events') {
                $query->whereNotNull('event_id');
            } elseif (!empty($source)) {
                $query->where('event_id', (int) $source);
            }
            if (!empty($filters['operator_id'])) {
                $query->where('initiated_by', (int) $filters['operator_id']);
            }
            if (!empty($filters['channel'])) {
                $filters['channel'] === 'unknown' ? $query->whereNull('source_channel') : $query->where('source_channel', $filters['channel']);
            }
            if (!empty($filters['status'])) {
                // The gateway ledger's own statuses (approved/declined/...) differ from the
                // revenue tables' Paid/Pending/Cancelled — map the shared filter sensibly.
                $map = ['Paid' => ['approved', 'finalised'], 'Pending' => ['initiated', 'in_progress'], 'Cancelled' => ['declined', 'failed', 'cancelled']];
                if (isset($map[$filters['status']])) {
                    $query->whereIn('status', $map[$filters['status']]);
                }
            }
            if (!empty($filters['date_from'])) {
                $query->whereDate('created_at', '>=', $filters['date_from']);
            }
            if (!empty($filters['date_to'])) {
                $query->whereDate('created_at', '<=', $filters['date_to']);
            }
            return $query;
        };

        $linklyTransactions = collect();
        if (!$providerFilter || $providerFilter === 'linkly') {
            $linklyQuery = $applyCommonFilters(
                LinklyTransaction::with(['eftTerminal', 'initiator', 'event'])->whereIn('txn_type', ['purchase', 'refund'])
            )->orderBy('created_at', 'desc');
            if ($limit !== null) {
                $linklyQuery->limit($limit);
            }
            $linklyTransactions = $linklyQuery->get();
        }

        $sciTransactions = collect();
        if (!$providerFilter || $providerFilter === 'cba_sci') {
            $sciQuery = $applyCommonFilters(
                SciTransaction::with(['eftTerminal', 'initiator', 'event'])
            )->orderBy('created_at', 'desc');
            if ($limit !== null) {
                $sciQuery->limit($limit);
            }
            $sciTransactions = $sciQuery->get();
        }

        $combined = $linklyTransactions->map(fn ($t) => (object) ['provider' => 'linkly', 'txn' => $t, 'created_at' => $t->created_at])
            ->concat($sciTransactions->map(fn ($t) => (object) ['provider' => 'cba_sci', 'txn' => $t, 'created_at' => $t->created_at]))
            ->sortByDesc('created_at');

        if ($limit !== null) {
            $combined = $combined->take($limit);
        }

        return $combined->values();
    }

    /**
     * Card-terminal health for a date range: approved / declined counts and the approval
     * rate across both providers (attempts that never reached a result are left out).
     */
    public static function terminalHealth(?string $from, ?string $to): array
    {
        $dated = function ($q) use ($from, $to) {
            if ($from) {
                $q->whereDate('created_at', '>=', $from);
            }
            if ($to) {
                $q->whereDate('created_at', '<=', $to);
            }
            return $q;
        };
        // Linkly keeps the outcome in `status` (approved/declined/cancelled/failed); CBA SCI
        // marks every completed attempt FINALISED and keeps the outcome in
        // result_financial_status (APPROVED/DECLINED/CANCELLED).
        $linkly = fn (array $outcomes) => $dated(DB::table('linkly_transactions')->where('txn_type', 'purchase')
            ->whereIn(DB::raw('UPPER(status)'), $outcomes))->count();
        $sci = fn (array $outcomes) => $dated(DB::table('sci_transactions')->where('txn_type', 'purchase')
            ->whereIn(DB::raw('UPPER(result_financial_status)'), $outcomes))->count();

        $approved = $linkly(['APPROVED']) + $sci(['APPROVED']);
        $declined = $linkly(['DECLINED', 'FAILED']) + $sci(['DECLINED', 'FAILED']);
        $cancelled = $linkly(['CANCELLED']) + $sci(['CANCELLED']);
        $attempts = $approved + $declined;

        return [
            'approved' => $approved,
            'declined' => $declined,
            'cancelled' => $cancelled,
            'attempts' => $attempts,
            // Approved out of approved + declined — a cancel is the customer/operator
            // stopping, not the card being refused.
            'rate' => $attempts > 0 ? round(100 * $approved / $attempts, 1) : null,
        ];
    }

    /**
     * Ticket best-sellers for a period: quantity and money per ticket, Paid orders only
     * (a ticket order is either Paid or not — there are no part payments).
     *
     * @return Collection<int, object{name:string, quantity:int, total:float}>
     */
    public static function ticketSales(array $filters): Collection
    {
        $orders = self::filteredQuery('ticket_orders', self::REVENUE_TABLES['ticket_orders'], $filters)
            ->where('payment_status', 'Paid')->select('id');

        return DB::table('ticket_order_items')
            ->whereIn('ticket_order_id', $orders)
            ->selectRaw('ticket_name as name, SUM(quantity) as quantity, SUM(line_total) as total')
            ->groupBy('ticket_name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => (object) ['name' => $r->name, 'quantity' => (int) $r->quantity, 'total' => (float) $r->total]);
    }

    /** The earliest record date (Y-m-d) in the ledger, for "All time" charts. */
    public static function firstDate(array $filters = []): ?string
    {
        $dates = [];
        foreach (self::REVENUE_TABLES as $table => $meta) {
            $d = self::filteredQuery($table, $meta, array_merge($filters, ['date_from' => null, 'date_to' => null]))->min($meta['date']);
            if ($d) {
                $dates[] = substr((string) $d, 0, 10);
            }
        }
        return $dates ? min($dates) : null;
    }
}
