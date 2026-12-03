<?php

namespace App\Http\Controllers;

use App\Models\LinklyTransaction;
use App\Models\SciTransaction;
use App\Models\Setting;
use App\Services\FinancialYear;
use App\Services\TransactionChannel;
use App\Services\TransactionReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The organisation-wide Transactions page: every payment record (devotee donations, guest
 * donations, ticket orders) as one revenue ledger, its Period Report (daily / weekly /
 * monthly), and the card-terminal gateway activity feed — plus Excel/PDF exports of
 * exactly what is on screen. All figures come from App\Services\TransactionReport (shared
 * with the Admin Dashboard, so the two can never disagree).
 *
 * source_channel (kiosk/register/pos/portal/staff_counter/public) is stamped at creation
 * time (see App\Services\TransactionChannel) — null on anything recorded before it
 * existed, shown as "Unknown" rather than guessed.
 */
class OrganisationReportController extends Controller
{
    private function isAdmin(): bool
    {
        $user = Auth::user();
        return $user && $user->role === 'Admin';
    }

    /**
     * Shared filter-parsing for the page and both exports, so an export can never drift
     * from what's on screen. A ?preset= (this_month, last_week, this_fy, ...) fills the date
     * range server-side, so a bookmarked "This month" link always means the current month.
     */
    private function parseFilters(Request $request): array
    {
        $dateFrom = $request->get('date_from');
        $dateTo = $request->get('date_to');
        if ($request->filled('preset') && ($range = TransactionReport::presetRange((string) $request->get('preset')))) {
            [$dateFrom, $dateTo] = $range;
        }

        $filters = [
            'event_id' => $request->get('event_id'), // numeric id | 'events' | 'general' | 'tickets' | blank
            'channel' => $request->get('channel'),
            'payment_method' => $request->get('payment_method'),
            'status' => $request->get('status'),
            'operator_id' => $request->get('operator_id'),
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];

        return [$filters, $request->get('provider')];
    }

    private function grain(Request $request): string
    {
        $grain = (string) $request->get('grain', 'month');
        return in_array($grain, ['day', 'week', 'month'], true) ? $grain : 'month';
    }

    /**
     * The period every money figure on the page is for — the same picker as the Dashboard:
     * ?period=<preset>|all|custom (&from=&to=). Older links that pass date_from/date_to or
     * preset= still work.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string} [preset|'all'|null(custom), from, to]
     */
    private function period(Request $request): array
    {
        $period = (string) $request->get('period', '');
        if ($period === '' && $request->filled('preset')) {
            $period = (string) $request->get('preset');
        }
        if ($period === '' && ($request->filled('date_from') || $request->filled('date_to'))) {
            $from = $request->get('date_from') ?: TransactionReport::firstDate() ?: now()->toDateString();
            $to = $request->get('date_to') ?: now()->toDateString();
            [$preset, $from, $to] = \App\Services\AdminDashboard::resolvePeriod('custom', $from, $to);
            return [$preset, $from, $to];
        }
        if ($period === '' && $request->get('status') === 'open') {
            $period = 'all'; // "Still owed" links mean everything owed, whenever it was pledged
        }
        if ($period === 'all') {
            return ['all', null, null];
        }

        return \App\Services\AdminDashboard::resolvePeriod($period ?: null, $request->get('from'), $request->get('to'));
    }

    /**
     * The financial year the page is for (the top-bar selector) and the narrower dates the
     * All transactions list is filtered to (Month, or From / To — always inside the year).
     * Links from before the year selector (?period=, ?preset=, ?date_from/to, ?status=open)
     * still land on the right records: their dates become the list's date filter.
     *
     * @return array{fy: int|string, from: ?string, to: ?string, listFrom: ?string, listTo: ?string, month: ?string}
     */
    private function year(Request $request): array
    {
        $legacy = !$request->has('fy') && ($request->filled('period') || $request->filled('preset')
            || $request->filled('date_from') || $request->filled('date_to') || $request->get('status') === 'open');
        if ($legacy) {
            [$p, $f, $t] = $this->period($request);
            if ($p === 'all') {
                return ['fy' => 'all', 'from' => null, 'to' => null, 'listFrom' => null, 'listTo' => null, 'month' => null];
            }
            $fy = FinancialYear::of($f);
            if (FinancialYear::of($t) !== $fy) {
                return ['fy' => 'all', 'from' => null, 'to' => null, 'listFrom' => $f, 'listTo' => $t, 'month' => null];
            }
            [$yf, $yt] = FinancialYear::range($fy);
            $whole = $f === $yf && $t >= $yt;
            return ['fy' => $fy, 'from' => $yf, 'to' => $yt, 'listFrom' => $whole ? null : $f, 'listTo' => $whole ? null : $t, 'month' => null];
        }

        $fy = FinancialYear::fromRequest($request);
        [$yf, $yt] = $fy === 'all' ? [null, null] : FinancialYear::range($fy);
        $valid = fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);

        $month = (string) $request->get('month', '');
        $listFrom = $listTo = null;
        if (preg_match('/^\d{4}-\d{2}$/', $month)) {
            $listFrom = \Carbon\Carbon::parse($month . '-01')->toDateString();
            $listTo = \Carbon\Carbon::parse($month . '-01')->endOfMonth()->toDateString();
        } else {
            $month = null;
            $listFrom = $valid($request->get('from')) ? $request->get('from') : null;
            $listTo = $valid($request->get('to')) ? $request->get('to') : null;
            if ($listFrom && $listTo && $listFrom > $listTo) {
                [$listFrom, $listTo] = [$listTo, $listFrom];
            }
        }
        // Keep the list inside the selected year.
        if ($yf) {
            if ($listFrom) { $listFrom = max($listFrom, $yf); }
            if ($listTo) { $listTo = min($listTo, $yt); }
            if (($listFrom || $listTo) && !$listFrom) { $listFrom = $yf; }
            if (($listFrom || $listTo) && !$listTo) { $listTo = $yt; }
        }

        return ['fy' => $fy, 'from' => $yf, 'to' => $yt, 'listFrom' => $listFrom, 'listTo' => $listTo, 'month' => $month];
    }

    /** Transactions › Overview (every type) — see show(). */
    public function transactions(Request $request)
    {
        return $this->show($request, 'all');
    }

    /** Transactions › Tickets: the same page, for ticket orders only. */
    public function tickets(Request $request)
    {
        return $this->show($request, 'tickets');
    }

    /**
     * One page, two views of the selected period:
     *   Insights          figures, trend, breakdowns and the period table — no filters to run.
     *   All transactions  the records themselves, with a few instant filters and exports.
     */
    private function show(Request $request, string $scope)
    {
        if (!$this->isAdmin()) {
            abort(403, 'Unauthorized access.');
        }

        $y = $this->year($request);
        ['fy' => $fy, 'from' => $from, 'to' => $to] = $y;
        $base = ['date_from' => $from, 'date_to' => $to];
        if ($scope === 'tickets') {
            $base['event_id'] = 'tickets';
        }

        // Insights — always the whole scope for the year, compared with the same dates last year.
        $stats = TransactionReport::computeStats($base + ['compare' => 'last_year']);
        $charts = TransactionReport::buildCharts($base);
        $insights = TransactionReport::generateInsights($stats, $charts, $base + ['compare' => 'last_year']);
        $chartFrom = $from ?: (TransactionReport::firstDate($base) ?: now()->toDateString());
        $chartTo = $to ?: now()->toDateString();
        $grain = in_array($request->get('grain'), ['day', 'week', 'month'], true) ? $request->get('grain') : 'month';
        // The chart follows the table, but never draws a bar per day for a whole year.
        $trend = \App\Services\AdminDashboard::trend($base, $chartFrom, $chartTo, $fy === 'all' ? 'month' : ($grain === 'day' ? 'week' : $grain));
        $periodTable = TransactionReport::periodBreakdown($base, $grain);
        $terminal = $scope === 'all' ? TransactionReport::terminalHealth($chartFrom, $chartTo) : null;
        $ticketSales = $scope === 'tickets' ? TransactionReport::ticketSales($base) : collect();

        // All transactions — the period plus the list filters.
        $list = [
            'type' => $scope === 'tickets' ? 'tickets' : (string) $request->get('type', $request->get('event_id', '')),
            'method' => (string) $request->get('method', $request->get('payment_method', '')),
            'status' => (string) $request->get('status', ''),
            'channel' => (string) $request->get('channel', ''),
        ];
        $dates = ['month' => $y['month'], 'from' => $y['month'] ? null : $y['listFrom'], 'to' => $y['month'] ? null : $y['listTo']];
        $ledgerFilters = [
            'date_from' => $y['listFrom'] ?? $from,
            'date_to' => $y['listTo'] ?? $to,
            'event_id' => $list['type'] ?: ($scope === 'tickets' ? 'tickets' : null),
            'payment_method' => $list['method'] ?: null,
            'status' => $list['status'] ?: null,
            'channel' => $list['channel'] ?: null,
        ];
        $rows = TransactionReport::fetchLedgerRows($ledgerFilters, 1000);

        $tab = $request->get('tab');
        $tab = in_array($tab, ['insights', 'list'], true) ? $tab
            : (in_array($tab, ['ledger', 'terminals'], true) || array_filter(array_diff_key($list, $scope === 'tickets' ? ['type' => 1] : [])) || array_filter($dates) ? 'list' : 'insights');

        $events = $scope === 'all'
            ? DB::table('events')->orderByDesc('event_date')->select('event_id', 'event_name')->get()
            : collect();

        $label = $fy === 'all' ? 'All years' : FinancialYear::label($fy);
        $months = $fy === 'all' ? [] : FinancialYear::months($fy);

        return view('admin.organisation-transactions', compact(
            'scope', 'fy', 'from', 'to', 'label', 'stats', 'charts', 'insights', 'trend', 'grain',
            'periodTable', 'terminal', 'ticketSales', 'list', 'dates', 'months', 'ledgerFilters', 'rows', 'tab', 'events'
        ));
    }

    /**
     * Card terminal log (Settings › Card terminals): every Linkly / CBA terminal attempt —
     * approved, declined or cancelled — for the period. Approvals already appear as Paid
     * transactions; this page is for checking terminals, not for revenue.
     */
    public function terminalLog(Request $request)
    {
        if (!$this->isAdmin()) {
            abort(403, 'Unauthorized access.');
        }
        [$preset, $from, $to] = $this->period($request);
        $filters = [
            'date_from' => $from, 'date_to' => $to,
            'event_id' => $request->get('event_id'),
            'operator_id' => $request->get('operator_id'),
        ];
        $provider = in_array($request->get('provider'), ['linkly', 'cba_sci'], true) ? $request->get('provider') : null;
        $gateway = TransactionReport::fetchGatewayActivity($filters, $provider, 500);
        $health = TransactionReport::terminalHealth($from ?: (TransactionReport::firstDate() ?: now()->toDateString()), $to ?: now()->toDateString());

        $events = DB::table('events')->orderByDesc('event_date')->select('event_id', 'event_name')->get();
        $operatorIds = LinklyTransaction::whereNotNull('initiated_by')->distinct()->pluck('initiated_by')
            ->merge(SciTransaction::whereNotNull('initiated_by')->distinct()->pluck('initiated_by'))->unique();
        $operators = DB::table('users')->whereIn('id', $operatorIds)->orderBy('name')->select('id', 'name')->get();
        $label = $preset === 'all' ? 'All time'
            : ($preset ? TransactionReport::PRESETS[$preset] : \Carbon\Carbon::parse($from)->format('j M Y') . ' – ' . \Carbon\Carbon::parse($to)->format('j M Y'));

        return view('admin.card-terminal-log', compact('preset', 'from', 'to', 'label', 'filters', 'provider', 'gateway', 'health', 'events', 'operators'));
    }

    /**
     * A plain-English summary of whichever filters are active, reused by both export
     * headers so the downloaded file is self-explanatory without the screen it came from.
     */
    private function describeFilters(array $filters, ?string $providerFilter): array
    {
        $lines = [];

        if (!empty($filters['event_id'])) {
            if ($filters['event_id'] === 'tickets') {
                $lines[] = 'Source: Pooja Portal (Tickets)';
            } elseif ($filters['event_id'] === 'events') {
                $lines[] = 'Source: All events';
            } elseif ($filters['event_id'] === 'general') {
                $lines[] = 'Source: General donations (no event)';
            } else {
                $event = DB::table('events')->where('event_id', (int) $filters['event_id'])->first();
                $lines[] = 'Source: ' . ($event->event_name ?? 'Event #' . $filters['event_id']);
            }
        }
        if (!empty($filters['channel'])) {
            $lines[] = 'Channel: ' . ($filters['channel'] === 'unknown' ? 'Unknown / Legacy' : TransactionChannel::label($filters['channel']));
        }
        if (!empty($filters['payment_method'])) {
            $lines[] = 'Payment Method: ' . $filters['payment_method'];
        }
        if (!empty($filters['status'])) {
            $lines[] = 'Status: ' . $filters['status'];
        }
        if (!empty($filters['operator_id'])) {
            $operator = DB::table('users')->where('id', (int) $filters['operator_id'])->first();
            $lines[] = 'Operator: ' . ($operator->name ?? '#' . $filters['operator_id']);
        }
        if ($providerFilter) {
            $lines[] = 'Card Provider: ' . ($providerFilter === 'linkly' ? 'Linkly Cloud' : 'CBA Smart Terminal');
        }
        if (!empty($filters['date_from']) || !empty($filters['date_to'])) {
            $lines[] = 'Date Range: ' . ($filters['date_from'] ?: 'Earliest') . ' to ' . ($filters['date_to'] ?: 'Today');
        }

        return $lines ?: ['No filters applied — showing all records.'];
    }

    /**
     * Full (uncapped) Excel export of the currently filtered view — a Summary sheet plus
     * one sheet per table, styled to match the existing event-donations export.
     */
    public function exportExcel(Request $request)
    {
        if (!$this->isAdmin()) {
            abort(403, 'Unauthorized access.');
        }

        [$filters, $providerFilter] = $this->parseFilters($request);

        $stats = TransactionReport::computeStats($filters);
        $rows = TransactionReport::fetchLedgerRows($filters, null);
        $gateway = TransactionReport::fetchGatewayActivity($filters, $providerFilter, null);
        $filterLines = $this->describeFilters($filters, $providerFilter);
        $temple = Setting::templeBranding();
        $gold = 'B8863A';

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

        // --- Summary sheet ---
        $summary = $spreadsheet->getActiveSheet();
        $summary->setTitle('Summary');
        $summary->setCellValue('A1', $temple['name']);
        $summary->setCellValue('A2', 'Transactions Report');
        $summary->setCellValue('A3', 'Generated ' . now()->format('d M Y, h:i A'));
        $summary->mergeCells('A1:B1')->mergeCells('A2:B2')->mergeCells('A3:B3');
        $summary->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $summary->getStyle('A2')->getFont()->setBold(true)->setSize(12)->getColor()->setRGB($gold);
        $summary->getStyle('A3')->getFont()->setItalic(true)->getColor()->setRGB('7B6B5A');

        $r = 5;
        $summary->setCellValue("A{$r}", 'Applied Filters');
        $summary->getStyle("A{$r}")->getFont()->setBold(true);
        $r++;
        foreach ($filterLines as $line) {
            $summary->setCellValue("A{$r}", $line);
            $r++;
        }

        $r += 1;
        $summaryRows = [
            ['Received', $temple['currency'] . ' ' . number_format($stats['total_paid'], 2)],
            ['Payments received', number_format($stats['paid_count'])],
            ['Average / Transaction', $temple['currency'] . ' ' . number_format($stats['average_txn'], 2)],
            ['Still owed (pledges + pending)', $temple['currency'] . ' ' . number_format($stats['pending_amount'], 2)],
            ['Still owed (count)', number_format($stats['pending_count'])],
            ['Cancelled Count', number_format($stats['cancelled_count'])],
            ['Total Records', number_format($stats['total_count'])],
        ];
        foreach ($summaryRows as [$label, $value]) {
            $summary->setCellValue("A{$r}", $label);
            $summary->setCellValue("B{$r}", $value);
            $summary->getStyle("A{$r}")->getFont()->setBold(true);
            $r++;
        }
        $summary->getColumnDimension('A')->setWidth(28);
        $summary->getColumnDimension('B')->setWidth(28);

        // --- Period Report sheet (daily / weekly / monthly, by payment method) ---
        $grain = $this->grain($request);
        $period = TransactionReport::periodBreakdown($filters, $grain);
        $ps = $spreadsheet->createSheet();
        $ps->setTitle(['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'][$grain] . ' Report');
        $headers = ['Period', 'Payments', 'Received'];
        foreach ($period['columns'] as $m) {
            $headers[] = TransactionReport::methodLabel($m);
        }
        $headers[] = 'Still owed';
        $headers[] = 'Owed (count)';
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        foreach ($headers as $i => $h) {
            $ps->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1) . '1', $h);
        }
        $ps->getStyle("A1:{$lastCol}1")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $ps->getStyle("A1:{$lastCol}1")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB($gold);
        $writeRow = function (int $row, string $label, array $b) use ($ps, $period) {
            $values = [$label, (int) $b['count'], round($b['received'], 2)];
            foreach ($period['columns'] as $m) {
                $values[] = round($b['methods'][$m] ?? 0, 2);
            }
            $values[] = round($b['owed'], 2);
            $values[] = (int) $b['owed_count'];
            foreach ($values as $i => $v) {
                $ps->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1) . $row, $v);
            }
        };
        $row = 2;
        foreach ($period['rows'] as $b) {
            $writeRow($row++, $b['label'], $b);
        }
        $writeRow($row, 'Total', $period['totals']);
        $ps->getStyle("A{$row}:{$lastCol}{$row}")->getFont()->setBold(true);
        $ps->getStyle("C2:{$lastCol}{$row}")->getNumberFormat()->setFormatCode('#,##0.00');
        $ps->getStyle("B2:B{$row}")->getNumberFormat()->setFormatCode('0');
        $ps->getStyle("{$lastCol}2:{$lastCol}{$row}")->getNumberFormat()->setFormatCode('0');
        $ps->getColumnDimension('A')->setWidth(26);
        for ($i = 2; $i <= count($headers); $i++) {
            $ps->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i))->setWidth(15);
        }
        $ps->freezePane('B2');

        // --- Unified Ledger sheet ---
        $ledger = $spreadsheet->createSheet();
        $ledger->setTitle('Unified Ledger');
        $ledgerHeaders = ['Date/Time', 'Source', 'Type', 'Donor/Customer', 'Channel', 'Method', 'Amount', 'Status', 'Operator'];
        foreach ($ledgerHeaders as $i => $h) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
            $ledger->setCellValue("{$col}1", $h);
        }
        $ledger->getStyle('A1:I1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $ledger->getStyle('A1:I1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB($gold);
        $row = 2;
        foreach ($rows as $txn) {
            $ledger->setCellValue("A{$row}", $txn->created_at->format('d M Y h:i A'));
            $ledger->setCellValue("B{$row}", $txn->source_label);
            $ledger->setCellValue("C{$row}", $txn->type);
            $ledger->setCellValue("D{$row}", $txn->donor ?? '—');
            $ledger->setCellValue("E{$row}", $txn->channel_label);
            $ledger->setCellValue("F{$row}", $txn->payment_method);
            $ledger->setCellValue("G{$row}", (float) $txn->amount);
            $ledger->setCellValue("H{$row}", $txn->status);
            $ledger->setCellValue("I{$row}", $txn->operator_name ?? '—');
            $row++;
        }
        if ($row > 2) {
            $ledger->getStyle("G2:G" . ($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');
        }
        foreach (range('A', 'I') as $col) {
            $ledger->getColumnDimension($col)->setWidth(18);
        }
        $ledger->freezePane('A2');

        // --- Gateway Activity sheet ---
        $gw = $spreadsheet->createSheet();
        $gw->setTitle('Gateway Activity');
        $gwHeaders = ['Date/Time', 'Source', 'Provider', 'Terminal', 'Type', 'Channel', 'Amount', 'Status', 'Operator'];
        foreach ($gwHeaders as $i => $h) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
            $gw->setCellValue("{$col}1", $h);
        }
        $gw->getStyle('A1:I1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $gw->getStyle('A1:I1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB($gold);
        $row = 2;
        foreach ($gateway as $g) {
            $gw->setCellValue("A{$row}", $g->created_at?->format('d M Y h:i A'));
            $gw->setCellValue("B{$row}", $g->txn->event?->event_name ?? 'Pooja Portal (Tickets)');
            $gw->setCellValue("C{$row}", $g->provider === 'linkly' ? 'Linkly Cloud' : 'CBA Smart Terminal');
            $gw->setCellValue("D{$row}", $g->txn->eftTerminal?->label ?? '—');
            $gw->setCellValue("E{$row}", strtolower($g->txn->txn_type ?? ''));
            $gw->setCellValue("F{$row}", TransactionChannel::label($g->txn->source_channel ?? null));
            $gw->setCellValue("G{$row}", (float) ($g->txn->amount ?? 0));
            $gw->setCellValue("H{$row}", $g->txn->status ?? '');
            $gw->setCellValue("I{$row}", $g->txn->initiator?->name ?? '—');
            $row++;
        }
        if ($row > 2) {
            $gw->getStyle("G2:G" . ($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');
        }
        foreach (range('A', 'I') as $col) {
            $gw->getColumnDimension($col)->setWidth(18);
        }
        $gw->freezePane('A2');

        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'transactions-export-' . now()->format('Y-m-d-His') . '.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * PDF export of the currently filtered view — capped at a generous row count per table
     * since a printable report has practical page limits; the Excel export above has no cap
     * for anyone who needs the complete dataset.
     */
    public function exportPdf(Request $request)
    {
        if (!$this->isAdmin()) {
            abort(403, 'Unauthorized access.');
        }

        [$filters, $providerFilter] = $this->parseFilters($request);
        $pdfRowCap = 1000;

        $stats = TransactionReport::computeStats($filters);
        $rows = TransactionReport::fetchLedgerRows($filters, $pdfRowCap);
        $gateway = TransactionReport::fetchGatewayActivity($filters, $providerFilter, $pdfRowCap);
        $filterLines = $this->describeFilters($filters, $providerFilter);
        $temple = Setting::templeBranding();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.exports.transactions-pdf', [
            'temple' => $temple,
            'stats' => $stats,
            'rows' => $rows,
            'gateway' => $gateway,
            'filterLines' => $filterLines,
            'rowsTruncated' => $rows->count() >= $pdfRowCap,
            'gatewayTruncated' => $gateway->count() >= $pdfRowCap,
            'generatedAt' => now()->format('d M Y, h:i A'),
        ])->setPaper('a4', 'landscape');

        $filename = 'transactions-export-' . now()->format('Y-m-d-His') . '.pdf';

        return $pdf->download($filename);
    }
}
