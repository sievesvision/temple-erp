<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Models\Setting;
use App\Models\RolePermission;
use App\Models\Event;
use App\Services\AuditLogService;
use App\Services\DonationPaymentService;
use App\Services\DonationReceiptService;
use App\Services\EventCoordinatorLevel;
use App\Services\TicketControllerLevel;
use App\Services\LinklyEftService;
use App\Models\LinklyTransaction;
use App\Models\DonationPayment;
use App\Models\EftTerminal;
use App\Services\StripeConfigService;
use Stripe\StripeClient;
use Stripe\Webhook;
use Stripe\Exception\SignatureVerificationException;

class DonationController extends Controller
{
    /**
     * Display the donations management panel.
     */
    public function manageDonations(Request $request)
    {
        $user = Auth::user();
        if (!$user || !RolePermission::can(session('active_role', $user->role), 'donations', 'view')) {
            abort(403, 'Unauthorized access.');
        }

        $canAddDonation = RolePermission::can(session('active_role', $user->role), 'donations', 'add');
        $canEditDonation = RolePermission::can(session('active_role', $user->role), 'donations', 'edit');
        $canDeleteDonation = RolePermission::can(session('active_role', $user->role), 'donations', 'delete');

        // The financial year selected at the top of the page (default: the current one).
        $fy = \App\Services\FinancialYear::fromRequest($request);
        $fyRange = $fy === 'all' ? null : \App\Services\FinancialYear::range($fy);
        $inYear = fn ($q, string $col) => $fyRange ? $q->whereBetween($col, [$fyRange[0], $fyRange[1] . ' 23:59:59']) : $q;

        // Fetch Devotee Donations
        $devoteeDonations = DB::table('donations')
            ->join('devotees', 'donations.devotee_id', '=', 'devotees.devotee_id')
            ->join('users', 'devotees.user_id', '=', 'users.id')
            ->leftJoin('events', 'donations.event_id', '=', 'events.event_id')
            ->select('donations.*', 'users.name as devotee_name', 'users.email', 'users.mobile', 'events.event_name')
            ->tap(fn ($q) => $inYear($q, 'donations.donation_date'))
            ->orderBy('donation_date', 'desc')
            ->orderBy('donations.created_at', 'desc')
            ->get();

        // Fetch Guest Donations
        $guestDonations = DB::table('donations_without_logins')
            ->leftJoin('events', 'donations_without_logins.event_id', '=', 'events.event_id')
            ->select('donations_without_logins.*', 'events.event_name')
            ->tap(fn ($q) => $inYear($q, 'donations_without_logins.donation_date'))
            ->orderBy('donation_date', 'desc')
            ->orderBy('donations_without_logins.created_at', 'desc')
            ->get();

        // Calculate Totals — both only count settled donations. Bank/Cash sit as 'Pending'
        // until an admin approves them (see approveGuestDonation()/approveDevoteeDonation()),
        // and Stripe attempts that are still Pending or ended up Cancelled/Failed don't count
        // as money received either.
        // Partial Pledge Payments: a Partially Paid pledge counts what's been received so far
        // (see DonationTotals — identical to the old Paid-only sum when there are none).
        \App\Services\DonationTotals::annotate($devoteeDonations, 'devotee');
        \App\Services\DonationTotals::annotate($guestDonations, 'guest');
        $devoteeTotal = $devoteeDonations->sum(fn ($r) => \App\Services\DonationTotals::received($r));
        $guestTotal = $guestDonations->sum(fn ($r) => \App\Services\DonationTotals::received($r));
        $ehundiTotal = $inYear(DB::table('ehundis'), 'ehundis.created_at')->sum('amount') ?: 0;
        $grandTotal = $devoteeTotal + $guestTotal + $ehundiTotal;

        // Normalize both donation sources into one shape so the admin panel can list them
        // in a single table/filter set, while $devoteeDonations/$guestDonations above are
        // still passed through as-is for their type-specific edit modals.
        $devoteeDonations->each(function ($d) {
            $d->donation_type = 'devotee';
            $d->display_id = 'DN' . str_pad($d->id, 5, '0', STR_PAD_LEFT);
            $d->display_name = $d->devotee_name;
            // For event-linked donations, $d->purpose holds the donor's selected donation
            // option(s) (e.g. "Annadanam Sponsorship, Pooja Sponsorship (x2)") — append it
            // instead of showing only the event name, so the chosen option is visible here.
            // display_option keeps just that raw value (blank for the generic placeholder)
            // as its own field, for the event-wise summary and the Excel export.
            $d->display_option = ($d->purpose && $d->purpose !== 'Event Donation') ? $d->purpose : '';
            $d->display_purpose = $d->event_name
                ? $d->event_name . ($d->display_option ? ' — ' . $d->display_option : '')
                : ($d->remarks ?: 'General Temple Fund');
        });

        $guestDonations->each(function ($g) {
            $g->donation_type = 'guest';
            $g->display_id = 'GD' . str_pad($g->id, 5, '0', STR_PAD_LEFT);
            $g->display_name = $g->donor_name;
            $g->display_option = ($g->purpose && $g->purpose !== 'Event Donation') ? $g->purpose : '';
            $g->display_purpose = $g->event_name
                ? $g->event_name . ($g->display_option ? ' — ' . $g->display_option : '')
                : ($g->purpose_details ?: $g->purpose);
        });

        // The Linkly-generated POS transaction reference (e.g. "EFT091716500372") for any
        // EFT Terminal donation — a different identifier from the donation's own
        // transaction_id (Linkly's RRN/auth code, the donor/bank-facing reference on the
        // receipt) — see EventDonationBreakdown::forEvent()'s own copy of this same lookup
        // for the per-event console's table.
        $linklyRefs = LinklyTransaction::where('txn_type', 'purchase')
            ->whereNotNull('donation_id')
            ->get()
            ->keyBy(fn ($t) => $t->donation_type . ':' . $t->donation_id);

        $allDonations = $devoteeDonations->concat($guestDonations)
            ->sortByDesc(fn ($row) => $row->donation_date . ' ' . $row->created_at)
            ->values()
            ->each(function ($row) use ($linklyRefs) {
                $row->linkly_txn_ref = $linklyRefs[$row->donation_type . ':' . $row->id]->pos_txn_ref ?? null;
            });

        // Event-wise donation tracking — totals per event, Paid-only (matches the totals
        // above), plus a Pending figure so admins can see what's still awaiting approval.
        // Three money figures, used the same way across the page:
        //   received  what has come in (DonationTotals::received)
        //   owed      pledges and part-paid balances still to come
        //   pending   recorded but awaiting approval (bank / cash to confirm)
        $figures = function ($rows) {
            $received = $rows->filter(fn ($r) => \App\Services\DonationTotals::hasReceived($r));
            $owed = $rows->filter(fn ($r) => in_array($r->payment_status, ['Pledge', 'Partially Paid'], true) && \App\Services\DonationTotals::isOpen($r));
            $pending = $rows->filter(fn ($r) => $r->payment_status === 'Pending');
            return [
                'donation_count' => $rows->count(),
                'paid_total' => $received->sum(fn ($r) => \App\Services\DonationTotals::received($r)),
                'paid_count' => $received->count(),
                'owed_total' => $owed->sum(fn ($r) => \App\Services\DonationTotals::outstanding($r)),
                'owed_count' => $owed->count(),
                'pending_total' => $pending->sum(fn ($r) => (float) $r->amount),
                'pending_count' => $pending->count(),
            ];
        };

        $eventSummary = $allDonations
            ->filter(fn ($row) => !empty($row->event_id))
            ->groupBy('event_id')
            ->map(fn ($rows) => (object) ([
                'event_id' => $rows->first()->event_id,
                'event_name' => $rows->first()->event_name,
            ] + $figures($rows)))
            ->sortByDesc('paid_total')
            ->values();

        // The year at a glance: every event, then general donations, then the total.
        $generalFigures = (object) (['event_id' => null, 'event_name' => 'Other donations'] + $figures($allDonations->filter(fn ($r) => empty($r->event_id))));
        $totalFigures = (object) (['event_id' => null, 'event_name' => 'Total'] + $figures($allDonations));

        // Fetch e-Hundi Donations
        $ehundiDonations = DB::table('ehundis')
            ->leftJoin('devotees', 'ehundis.devotee_id', '=', 'devotees.devotee_id')
            ->leftJoin('users', 'devotees.user_id', '=', 'users.id')
            ->select('ehundis.*', 'users.name as devotee_name', 'users.email', 'users.mobile')
            ->tap(fn ($q) => $inYear($q, 'ehundis.created_at'))
            ->orderBy('created_at', 'desc')
            ->get();

        // Fetch Devotees list for the dropdown
        $devotees = DB::table('devotees')
            ->join('users', 'devotees.user_id', '=', 'users.id')
            ->select('devotees.devotee_id', 'users.name', 'users.email')
            ->orderBy('users.name', 'asc')
            ->get();

        // Fetch Events list for the donation-linking dropdown — eager-loaded with their
        // configured donation options (tiers) so the Add/Edit donation forms can offer the
        // same option checkboxes a donor would see on the event's own donation page.
        $events = Event::with('donationOptions')
            ->orderBy('event_date', 'desc')
            ->get();
        $eventOptionsByEventId = $events->keyBy('event_id')->map(fn ($e) => $e->donationOptions);

        // Which payment methods show up in the "Log Devotee/Guest Donation" forms — set in
        // System Settings > Donations & Payments.
        $enabledPaymentMethods = \App\Services\PaymentMethods::offline();

        // Structured per-option breakdown for every donation, keyed "type:id" — lets the
        // per-event view show one column per configured donation option with the actual
        // amount the donor put toward it, instead of a single flattened purpose string.
        $donationSelections = DB::table('donation_selections')->get()
            ->groupBy(fn ($s) => $s->donation_type . ':' . $s->donation_id);

        // Pivoted rows per event: each donation row plus an option_id => amount map (only
        // populated for donations made with the new structured tier picker) and an
        // 'other_amount' catch-all for anything not attributable to a specific option
        // (older free-text donations, or a plain "Event Donation" with no tier chosen).
        $eventDonationRows = $eventOptionsByEventId->map(function ($options, $eventId) use ($allDonations, $donationSelections) {
            return $allDonations->where('event_id', $eventId)->values()->map(function ($row) use ($options, $donationSelections) {
                $selections = $donationSelections[$row->donation_type . ':' . $row->id] ?? collect();
                $optionAmounts = [];
                $matchedTotal = 0;
                foreach ($options as $opt) {
                    $amt = (float) $selections->where('event_donation_option_id', $opt->id)->sum('amount');
                    $optionAmounts[$opt->id] = $amt;
                    $matchedTotal += $amt;
                }
                $row->option_amounts = $optionAmounts;
                $row->other_amount = round($row->amount - $matchedTotal, 2);
                if ($row->other_amount < 0.01) {
                    $row->other_amount = 0;
                }
                return $row;
            });
        });

        // Pre-shaped for the Add Donation modals' JS tier picker — built here rather than
        // inline in the Blade @json() directive, since a nested multi-line closure inside
        // @json() confuses Blade's own paren/bracket matching at compile time.
        $eventDonationOptionsForJs = $events->mapWithKeys(function ($e) {
            return [$e->event_id => $e->donationOptions->map(function ($o) {
                return [
                    'id' => $o->id,
                    'label' => $o->label,
                    'amount' => $o->amount === null ? null : (float) $o->amount,
                    'allow_quantity' => (bool) $o->allow_quantity,
                ];
            })->values()];
        });

        return view('admin.manage-donations', compact(
            'fy',
            'devoteeDonations',
            'guestDonations',
            'allDonations',
            'eventSummary',
            'generalFigures',
            'totalFigures',
            'ehundiDonations',
            'devoteeTotal',
            'guestTotal',
            'ehundiTotal',
            'grandTotal',
            'devotees',
            'events',
            'eventOptionsByEventId',
            'eventDonationOptionsForJs',
            'donationSelections',
            'eventDonationRows',
            'enabledPaymentMethods',
            'canAddDonation',
            'canEditDonation',
            'canDeleteDonation'
        ));
    }

    /**
     * Export all devotee + guest donations as CSV (opens directly in Excel) — includes
     * the event name and the donor's selected donation option as separate columns.
     */
    public function export(Request $request)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        $eventId = $request->filled('event_id') ? (int) $request->query('event_id') : null;

        $isCoordinatorForEvent = $user && $activeRole === 'Event Coordinator' && $eventId
            && DB::table('event_coordinators')->where('user_id', $user->id)->where('event_id', $eventId)->exists();

        if (!$user || !(RolePermission::can($activeRole, 'donations', 'view') || $isCoordinatorForEvent)) {
            abort(403, 'Unauthorized access.');
        }

        if ($eventId) {
            return $this->exportEventDonations($eventId);
        }

        // The year the Donations page was showing (no ?fy = every year, as before).
        $fy = $request->has('fy') ? \App\Services\FinancialYear::fromRequest($request) : 'all';
        $fyRange = $fy === 'all' ? null : \App\Services\FinancialYear::range($fy);
        $inYear = fn ($q, string $col) => $fyRange ? $q->whereBetween($col, [$fyRange[0], $fyRange[1] . ' 23:59:59']) : $q;

        $devoteeDonations = DB::table('donations')
            ->join('devotees', 'donations.devotee_id', '=', 'devotees.devotee_id')
            ->join('users', 'devotees.user_id', '=', 'users.id')
            ->leftJoin('events', 'donations.event_id', '=', 'events.event_id')
            ->select('donations.*', 'users.name as devotee_name', 'users.email', 'users.mobile', 'events.event_name')
            ->tap(fn ($q) => $inYear($q, 'donations.donation_date'))
            ->orderBy('donation_date', 'desc')
            ->get()
            ->map(function ($d) {
                $d->donation_type = 'Devotee';
                $d->display_id = 'DN' . str_pad($d->id, 5, '0', STR_PAD_LEFT);
                $d->display_name = $d->devotee_name;
                $d->display_option = ($d->purpose && $d->purpose !== 'Event Donation') ? $d->purpose : '';
                return $d;
            });

        $guestDonations = DB::table('donations_without_logins')
            ->leftJoin('events', 'donations_without_logins.event_id', '=', 'events.event_id')
            ->select('donations_without_logins.*', 'events.event_name')
            ->tap(fn ($q) => $inYear($q, 'donations_without_logins.donation_date'))
            ->orderBy('donation_date', 'desc')
            ->get()
            ->map(function ($g) {
                $g->donation_type = 'Guest';
                $g->display_id = 'GD' . str_pad($g->id, 5, '0', STR_PAD_LEFT);
                $g->display_name = $g->donor_name;
                $g->display_option = ($g->purpose && $g->purpose !== 'Event Donation') ? $g->purpose : '';
                return $g;
            });

        $rows = $devoteeDonations->concat($guestDonations)
            ->sortByDesc(fn ($row) => $row->donation_date . ' ' . $row->created_at)
            ->values();

        $filename = 'donations-export-' . now()->format('Y-m-d') . '.csv';

        $callback = function () use ($rows) {
            $out = fopen('php://output', 'w');
            // BOM so Excel detects UTF-8 correctly instead of mangling non-ASCII names.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Donation ID', 'Type', 'Name', 'Email', 'Mobile', 'Amount', 'Payment Method', 'Status', 'Event', 'Donation Option', 'Dedication / Remarks', 'Transaction ID', 'Donation Date']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->display_id,
                    $row->donation_type,
                    $row->display_name,
                    $row->email ?? '',
                    $row->mobile ?? '',
                    $row->amount,
                    $row->payment_method,
                    $row->payment_status,
                    $row->event_name ?? '',
                    $row->display_option,
                    $row->donation_type === 'Guest' ? ($row->purpose_details ?? '') : ($row->remarks ?? ''),
                    $row->transaction_id,
                    $row->donation_date,
                ]);
            }
            fclose($out);
        };

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Export one event's donations as CSV, with a column per that event's configured
     * donation option (matching the Event Donations tab's pivoted table) instead of the
     * flat "Donation Option" text column the general export uses.
     */
    private function exportEventDonations(int $eventId)
    {
        $breakdown = \App\Services\EventDonationBreakdown::forEvent($eventId);
        if (!$breakdown['event']) {
            abort(404, 'Event not found.');
        }

        return $this->renderEventDonationsWorkbook($breakdown['event'], $breakdown['options'], $breakdown['rows']);
    }

    /**
     * Builds the actual .xlsx workbook for exportEventDonations() — a temple-name banner,
     * report title/generated-at line, a styled header row, the donation rows with one
     * column per configured option, and a bold totals row with real SUM() formulas.
     */
    private function renderEventDonationsWorkbook(Event $event, $options, $rows)
    {
        $templeName = Setting::get('temple_name', 'Temple Donation Report');
        $currency = Setting::get('currency_code', 'AUD');

        $headers = array_merge(
            ['Donation ID', 'Type', 'Name', 'Email', 'Mobile'],
            $options->pluck('label')->all(),
            [
                'Other', 'Total Amount', 'Payment Method', 'Payment Status',
                'Transaction ID', 'Bank Name', 'Bank Account No', 'Bank IFSC', 'Bank Branch',
                'Dedication / Remarks', 'Donation Date', 'Recorded At',
            ]
        );
        // Fixed, deliberately narrow widths (in Excel "characters") instead of auto-size —
        // auto-size lets one long email or dedication note balloon the whole sheet. Text
        // columns stay just wide enough to identify at a glance (full value is always one
        // click away in the formula bar); amount columns only ever hold a short number.
        $widths = array_merge(
            [12, 9, 18, 20, 13],
            array_fill(0, $options->count(), 13),
            [10, 13, 13, 11, 16, 13, 13, 10, 12, 16, 12, 15]
        );
        $colCount = count($headers);
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colCount);

        // Amount columns are: the option columns, then Other, then Total Amount.
        $amountStartCol = 6;
        $amountEndCol = $amountStartCol + $options->count() + 1;

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        $summarySheet = $spreadsheet->getActiveSheet();
        $summarySheet->setTitle('Summary');
        $this->buildEventDonationsSummarySheet($summarySheet, $event, $options, $rows, $templeName, $currency);

        $sheet = $spreadsheet->createSheet();
        $safeTitle = preg_replace('/[\\\\\/\?\*\[\]:]/', '', $event->event_name);
        $sheet->setTitle(\Illuminate\Support\Str::limit($safeTitle, 28, ''));

        $sheet->setCellValue('A1', $templeName);
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16)->setName('Calibri');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(26);

        $sheet->setCellValue('A2', 'Event Donations Report — ' . $event->event_name);
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(12)->getColor()->setRGB('B8863A');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A3', 'Generated on ' . now()->format('d M Y, h:i A') . ' · ' . $rows->count() . ' donation(s)');
        $sheet->mergeCells("A3:{$lastCol}3");
        $sheet->getStyle('A3')->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('999999');
        $sheet->getStyle('A3')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        $headerRow = 5;
        foreach ($headers as $i => $label) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$col}{$headerRow}", $label);
        }
        $headerRange = "A{$headerRow}:{$lastCol}{$headerRow}";
        $sheet->getStyle($headerRange)->getFont()->setBold(true)->setSize(9)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle($headerRange)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('B8863A');
        $sheet->getStyle($headerRange)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER)->setWrapText(true);
        $sheet->getRowDimension($headerRow)->setRowHeight(32);

        $rowIndex = $headerRow + 1;
        $firstDataRow = $rowIndex;
        foreach ($rows as $row) {
            $isGuest = $row->donation_type === 'guest';
            $data = [
                $row->display_id,
                $isGuest ? 'Guest' : 'Devotee',
                $row->display_name,
                $row->email ?? '',
                $row->mobile ?? '',
            ];
            foreach ($options as $opt) {
                $data[] = $row->option_amounts[$opt->id] > 0 ? (float) $row->option_amounts[$opt->id] : null;
            }
            $data[] = $row->other_amount > 0 ? (float) $row->other_amount : null;
            $data[] = (float) $row->amount;
            $data[] = $row->payment_method;
            $data[] = $row->payment_status;
            $data[] = $row->transaction_id;
            $data[] = $isGuest ? ($row->bank_name ?? '') : '';
            $data[] = $isGuest ? ($row->bank_account_no ?? '') : '';
            $data[] = $isGuest ? ($row->bank_ifsc ?? '') : '';
            $data[] = $isGuest ? ($row->bank_branch ?? '') : '';
            $data[] = $isGuest ? ($row->purpose_details ?? '') : ($row->remarks ?? '');
            $data[] = $row->donation_date;
            $data[] = $row->created_at;

            foreach ($data as $i => $value) {
                $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
                $sheet->setCellValue("{$col}{$rowIndex}", $value);
            }

            // Zebra striping so a long row of numbers stays easy to track across the sheet.
            if (($rowIndex - $firstDataRow) % 2 === 1) {
                $sheet->getStyle("A{$rowIndex}:{$lastCol}{$rowIndex}")->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('FBF8F3');
            }
            $rowIndex++;
        }
        $lastDataRow = max($rowIndex - 1, $firstDataRow);

        // Totals row — real SUM() formulas over the amount columns, not just a static number.
        $sheet->setCellValue("A{$rowIndex}", 'TOTAL');
        $sheet->mergeCells("A{$rowIndex}:E{$rowIndex}");
        for ($c = $amountStartCol; $c <= $amountEndCol; $c++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $sheet->setCellValue("{$colLetter}{$rowIndex}", "=SUM({$colLetter}{$firstDataRow}:{$colLetter}{$lastDataRow})");
        }
        $totalsRange = "A{$rowIndex}:{$lastCol}{$rowIndex}";
        $sheet->getStyle($totalsRange)->getFont()->setBold(true);
        $sheet->getStyle($totalsRange)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('FDF6EA');
        $sheet->getStyle($totalsRange)->getBorders()->getTop()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_MEDIUM);

        // Currency formatting (with the temple's currency code) and right-alignment on
        // every amount column, header through totals row.
        for ($c = $amountStartCol; $c <= $amountEndCol; $c++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $amountRange = "{$colLetter}{$firstDataRow}:{$colLetter}{$rowIndex}";
            $sheet->getStyle($amountRange)->getNumberFormat()->setFormatCode('"' . $currency . '" #,##0.00');
            $sheet->getStyle($amountRange)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
        }

        // Wrap text in every data cell so anything longer than its column (a long email,
        // dedication note, etc.) wraps onto extra lines within the cell instead of visually
        // spilling into the next column — Excel only clips that overflow when the neighbour
        // isn't empty, and several columns here legitimately are, so wrapping is the
        // reliable fix rather than relying on that.
        $sheet->getStyle("A{$firstDataRow}:{$lastCol}{$lastDataRow}")->getAlignment()->setWrapText(true)->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP);

        // Type / Payment Status / Donation Date read better centered than left-aligned.
        // Their position shifts with how many option columns an event has, so look them up
        // by header label rather than a fixed letter.
        foreach (['Type', 'Payment Status', 'Donation Date'] as $label) {
            $idx = array_search($label, $headers, true);
            if ($idx === false) {
                continue;
            }
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->getStyle("{$colLetter}{$firstDataRow}:{$colLetter}{$lastDataRow}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        }

        // Light borders around the whole table and fixed column widths (see $widths above).
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$rowIndex}")->getBorders()->getAllBorders()
            ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)->getColor()->setRGB('E0D8C8');
        foreach ($widths as $i => $width) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
            $sheet->getColumnDimension($colLetter)->setWidth($width);
        }

        // Freeze both the header rows AND the first three identity columns (ID/Type/Name),
        // so scrolling right to check an amount never loses track of who the row belongs to.
        $sheet->freezePane('D' . $firstDataRow);

        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'event-donations-' . \Illuminate\Support\Str::slug($event->event_name) . '-' . now()->format('Y-m-d') . '.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Builds the "Summary" sheet (opened first) for the event donations workbook: an
     * at-a-glance overview (paid/pending totals and counts), a payment-method breakdown, and
     * a per-donation-option category breakdown — both based on Paid donations only, since
     * Pending amounts aren't real money received yet. Pending is called out separately in red
     * and deliberately excluded from every total, per how the temple actually reconciles cash.
     */
    private function buildEventDonationsSummarySheet($sheet, Event $event, $options, $rows, string $templeName, string $currency): void
    {
        $amountFormat = '"' . $currency . '" #,##0.00';
        $gold = 'B8863A';
        $teal = '0F9D6A';
        $red = 'C0392B';
        $lastCol = 'E';

        $sheet->getColumnDimension('A')->setWidth(26);
        $sheet->getColumnDimension('B')->setWidth(18);
        $sheet->getColumnDimension('C')->setWidth(3);
        $sheet->getColumnDimension('D')->setWidth(26);
        $sheet->getColumnDimension('E')->setWidth(18);

        $sheet->setCellValue('A1', $templeName);
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(26);

        $sheet->setCellValue('A2', 'Donation Balance Summary — ' . $event->event_name);
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(12)->getColor()->setRGB($gold);
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A3', 'Generated on ' . now()->format('d M Y, h:i A'));
        $sheet->mergeCells("A3:{$lastCol}3");
        $sheet->getStyle('A3')->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('999999');
        $sheet->getStyle('A3')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        // Partial Pledge Payments — same received/outstanding definition as the console
        // (DonationTotals); unchanged from the old Paid/Pending split when there are no
        // Pledge/Partially Paid rows.
        $paidRows = $rows->filter(fn ($r) => \App\Services\DonationTotals::hasReceived($r));
        $pendingRows = $rows->filter(fn ($r) => \App\Services\DonationTotals::isOpen($r));
        $excludedRows = $rows->whereIn('payment_status', ['Cancelled', 'Failed']);
        $receivedShare = fn ($r) => (float) $r->amount > 0 ? \App\Services\DonationTotals::received($r) / (float) $r->amount : 0;
        $paidTotal = $paidRows->sum(fn ($r) => \App\Services\DonationTotals::received($r));
        $pendingTotal = $pendingRows->sum(fn ($r) => \App\Services\DonationTotals::outstanding($r));
        $excludedTotal = $excludedRows->sum('amount');

        // --- Overview stat cards (row 5 = labels, row 6 = values) ---
        $cards = [
            ['col' => 'A', 'label' => 'PAID TOTAL', 'value' => $paidTotal, 'isAmount' => true, 'color' => $teal],
            ['col' => 'B', 'label' => 'PENDING TOTAL', 'value' => $pendingTotal, 'isAmount' => true, 'color' => $red],
            ['col' => 'D', 'label' => 'PAID DONATIONS', 'value' => $paidRows->count(), 'isAmount' => false, 'color' => '333333'],
            ['col' => 'E', 'label' => 'TOTAL DONATIONS', 'value' => $rows->count(), 'isAmount' => false, 'color' => '333333'],
        ];
        foreach ($cards as $card) {
            $sheet->setCellValue("{$card['col']}5", $card['label']);
            $sheet->setCellValue("{$card['col']}6", $card['value']);
            $sheet->getStyle("{$card['col']}5")->getFont()->setBold(true)->setSize(8)->getColor()->setRGB('857A6B');
            $sheet->getStyle("{$card['col']}6")->getFont()->setBold(true)->setSize(16)->getColor()->setRGB($card['color']);
            if ($card['isAmount']) {
                $sheet->getStyle("{$card['col']}6")->getNumberFormat()->setFormatCode($amountFormat);
            }
            $sheet->getStyle("{$card['col']}5:{$card['col']}6")->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('FBF8F3');
            $sheet->getStyle("{$card['col']}5:{$card['col']}6")->getBorders()->getAllBorders()
                ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)->getColor()->setRGB('E0D8C8');
        }
        $sheet->getRowDimension(6)->setRowHeight(24);

        // --- Payment method breakdown (Paid only), left column ---
        $normalizeMethod = function (?string $method) {
            $method = trim((string) $method);
            if (in_array($method, ['Bank', 'Bank Transfer'], true)) {
                return 'Bank Transfer';
            }
            return $method !== '' ? $method : 'Unspecified';
        };
        $preferredOrder = ['Cash', 'Bank Transfer', 'Stripe', 'Cheque'];
        $methodTotalsRaw = [];
        foreach ($paidRows as $r) {
            foreach (\App\Services\DonationTotals::receivedByMethod($r) as $m => $amt) {
                $methodTotalsRaw[$normalizeMethod($m)] = ($methodTotalsRaw[$normalizeMethod($m)] ?? 0) + $amt;
            }
        }
        $methodTotals = collect($methodTotalsRaw);
        $methodTotals = $methodTotals->sortBy(function ($total, $method) use ($preferredOrder) {
            $pos = array_search($method, $preferredOrder, true);
            return $pos === false ? 99 : $pos;
        });

        $sectionRow = 8;
        $sheet->setCellValue("A{$sectionRow}", 'PAYMENT METHOD BREAKDOWN (PAID)');
        $sheet->mergeCells("A{$sectionRow}:B{$sectionRow}");
        $sheet->getStyle("A{$sectionRow}")->getFont()->setBold(true)->setSize(9)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle("A{$sectionRow}:B{$sectionRow}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB($gold);
        $sheet->getStyle("A{$sectionRow}:B{$sectionRow}")->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension($sectionRow)->setRowHeight(20);

        $r = $sectionRow + 1;
        foreach ($methodTotals as $method => $total) {
            $sheet->setCellValue("A{$r}", $method);
            $sheet->setCellValue("B{$r}", (float) $total);
            $sheet->getStyle("B{$r}")->getNumberFormat()->setFormatCode($amountFormat);
            $sheet->getStyle("B{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
            $r++;
        }
        $sheet->setCellValue("A{$r}", 'Total Received (Paid)');
        $sheet->setCellValue("B{$r}", (float) $paidTotal);
        $sheet->getStyle("A{$r}:B{$r}")->getFont()->setBold(true);
        $sheet->getStyle("A{$r}:B{$r}")->getBorders()->getTop()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_MEDIUM);
        $sheet->getStyle("B{$r}")->getNumberFormat()->setFormatCode($amountFormat);
        $sheet->getStyle("B{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
        $r += 2;

        $sheet->setCellValue("A{$r}", 'Pending (awaiting payment)');
        $sheet->setCellValue("B{$r}", (float) $pendingTotal);
        $sheet->getStyle("A{$r}:B{$r}")->getFont()->setBold(true)->getColor()->setRGB($red);
        $sheet->getStyle("B{$r}")->getFont()->setBold(true)->getColor()->setRGB($red);
        $sheet->getStyle("B{$r}")->getNumberFormat()->setFormatCode($amountFormat);
        $sheet->getStyle("B{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
        $r++;
        $sheet->setCellValue("A{$r}", 'Not included in totals above');
        $sheet->getStyle("A{$r}")->getFont()->setItalic(true)->setSize(8)->getColor()->setRGB($red);
        $r++;

        if ($excludedTotal > 0) {
            $sheet->setCellValue("A{$r}", 'Cancelled / Failed (excluded)');
            $sheet->setCellValue("B{$r}", (float) $excludedTotal);
            $sheet->getStyle("A{$r}:B{$r}")->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('999999');
            $sheet->getStyle("B{$r}")->getNumberFormat()->setFormatCode($amountFormat);
            $sheet->getStyle("B{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
        }
        $paymentSectionEnd = $r;

        // --- Category breakdown (Paid only, one row per donation option + Other), right column ---
        $categoryTotals = [];
        foreach ($options as $opt) {
            $categoryTotals[$opt->label] = $paidRows->sum(fn ($row) => ($row->option_amounts[$opt->id] ?? 0) * $receivedShare($row));
        }
        $otherTotal = $paidRows->sum(fn ($row) => ($row->other_amount ?? 0) * $receivedShare($row));
        if ($otherTotal > 0 || empty($categoryTotals)) {
            $categoryTotals['Other'] = $otherTotal;
        }

        $sheet->setCellValue("D{$sectionRow}", 'DONATION CATEGORY BREAKDOWN (PAID)');
        $sheet->mergeCells("D{$sectionRow}:E{$sectionRow}");
        $sheet->getStyle("D{$sectionRow}")->getFont()->setBold(true)->setSize(9)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle("D{$sectionRow}:E{$sectionRow}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB($teal);
        $sheet->getStyle("D{$sectionRow}:E{$sectionRow}")->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);

        $r = $sectionRow + 1;
        foreach ($categoryTotals as $label => $total) {
            $sheet->setCellValue("D{$r}", $label);
            $sheet->setCellValue("E{$r}", (float) $total);
            $sheet->getStyle("D{$r}")->getAlignment()->setWrapText(true);
            $sheet->getStyle("E{$r}")->getNumberFormat()->setFormatCode($amountFormat);
            $sheet->getStyle("E{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
            $r++;
        }
        $sheet->setCellValue("D{$r}", 'Total (Paid)');
        $sheet->setCellValue("E{$r}", (float) $paidTotal);
        $sheet->getStyle("D{$r}:E{$r}")->getFont()->setBold(true);
        $sheet->getStyle("D{$r}:E{$r}")->getBorders()->getTop()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_MEDIUM);
        $sheet->getStyle("E{$r}")->getNumberFormat()->setFormatCode($amountFormat);
        $sheet->getStyle("E{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
        $categorySectionEnd = $r;

        // --- Grand total, spanning both columns below whichever section is taller ---
        $grandTotalRow = max($paymentSectionEnd, $categorySectionEnd) + 2;
        $sheet->setCellValue("A{$grandTotalRow}", 'GRAND TOTAL RAISED (PAID)');
        $sheet->mergeCells("A{$grandTotalRow}:D{$grandTotalRow}");
        $sheet->setCellValue("E{$grandTotalRow}", (float) $paidTotal);
        $sheet->getStyle("A{$grandTotalRow}:E{$grandTotalRow}")->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle("A{$grandTotalRow}:E{$grandTotalRow}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('FDF6EA');
        $sheet->getStyle("A{$grandTotalRow}:E{$grandTotalRow}")->getBorders()->getTop()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THICK)->getColor()->setRGB($gold);
        $sheet->getStyle("A{$grandTotalRow}:E{$grandTotalRow}")->getBorders()->getBottom()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THICK)->getColor()->setRGB($gold);
        $sheet->getStyle("E{$grandTotalRow}")->getNumberFormat()->setFormatCode($amountFormat);
        $sheet->getStyle("E{$grandTotalRow}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
        $sheet->getRowDimension($grandTotalRow)->setRowHeight(24);

        $sheet->getStyle("A{$sectionRow}:E{$grandTotalRow}")->getFont()->setName('Calibri')->setSize(10);
        $sheet->setSelectedCell('A1');
    }

    /**
     * Whether the given user/active-role may record a new donation, optionally against a
     * specific event. The normal RolePermission grid covers Admin/Committee/Accountant as
     * today; an Event Coordinator has no grid entries at all (see RolePermission::roles())
     * and is instead authorized per-event via the event_coordinators pivot — only for the
     * specific event they're recording against (at least 'entry' level), never a blank/
     * general-fund donation.
     */
    public function canRecordDonation($user, ?string $activeRole, $eventId): bool
    {
        if (RolePermission::can($activeRole, 'donations', 'add')) {
            return true;
        }

        if ($activeRole === 'Event Coordinator' && $eventId) {
            return EventCoordinatorLevel::atLeast(EventCoordinatorLevel::of((int) $eventId, $user->id), 'entry');
        }

        return false;
    }

    /**
     * Shared by pollEftCharge()/cancelEftCharge()/sendEftKey() — these three act on a
     * Linkly session generically, regardless of what it's actually paying for, so they must
     * accept anyone authorised to have started ONE of the record types that flow through
     * startEftCharge(): a donation (canRecordDonation()) or a standalone ticket order
     * ('tickets' add permission — never event-scoped, since tickets aren't tied to an event).
     */
    public function canUseEftTerminal($user, ?string $activeRole, $eventId): bool
    {
        if ($this->canRecordDonation($user, $activeRole, $eventId) || RolePermission::can($activeRole, 'tickets', 'add')) {
            return true;
        }

        if ($activeRole === 'Ticket Controller') {
            return TicketControllerLevel::atLeast(TicketControllerLevel::of($user->id), 'entry');
        }

        return false;
    }

    /**
     * Whether the given user/active-role may manage (edit/approve/resend/check-status) a
     * donation belonging to $eventId — same per-event coordinator carve-out as
     * canRecordDonation(), reusable for actions on an existing donation. $minLevel lets a
     * caller require 'admin' for something more sensitive than the 'entry' default, though
     * nothing currently needs that.
     */
    private function canManageDonationForEvent($user, ?string $activeRole, $eventId, string $minLevel = 'entry'): bool
    {
        if (RolePermission::can($activeRole, 'donations', 'edit')) {
            return true;
        }

        if ($activeRole === 'Event Coordinator' && $eventId) {
            return EventCoordinatorLevel::atLeast(EventCoordinatorLevel::of((int) $eventId, $user->id), $minLevel);
        }

        return false;
    }

    /**
     * Persist the per-option breakdown of a tiered donation (from the "selections_json"
     * hidden field built by the public donate-form and the admin Add Donation modals), so
     * the per-event donations view can show one column per configured option instead of
     * just a flattened purpose string. Silently no-ops for non-tiered donations.
     */
    private function saveDonationSelections(string $donationType, int $donationId, ?string $selectionsJson): void
    {
        if (!$selectionsJson) {
            return;
        }

        $selections = json_decode($selectionsJson, true);
        if (!is_array($selections) || empty($selections)) {
            return;
        }

        foreach ($selections as $selection) {
            if (empty($selection['label']) || !isset($selection['amount']) || (float) $selection['amount'] <= 0) {
                continue;
            }

            DB::table('donation_selections')->insert([
                'donation_type' => $donationType,
                'donation_id' => $donationId,
                'event_donation_option_id' => $selection['option_id'] ?? null,
                'option_label' => $selection['label'],
                'quantity' => $selection['quantity'] ?? null,
                'amount' => $selection['amount'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Store a manually recorded Devotee donation.
     */
    /**
     * A new donation for an event whose Donations switch is off is refused everywhere (public
     * page, portal, POS, kiosk, EFT). Returns the refusal, or null when donations are open.
     * Editing or completing donations that already exist is not affected.
     */
    private function donationsOffResponse(Request $request, bool $json = false)
    {
        $event = $request->filled('event_id') ? Event::find($request->input('event_id')) : null;
        if (!$event || $event->acceptsDonationsSwitch()) {
            return null;
        }
        $message = 'Donations are switched off for ' . $event->event_name . '.';
        if ($json || $request->wantsJson() || $request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        return redirect()->back()->with('error', $message)->withInput();
    }

    public function storeDevoteeDonation(Request $request)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        if (!$user || !$this->canRecordDonation($user, $activeRole, $request->input('event_id'))) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
            }
            return redirect()->back()->with('error', 'Unauthorized access.');
        }
        if ($off = $this->donationsOffResponse($request)) {
            return $off;
        }

        $validated = $request->validate([
            'devotee_id' => 'required|exists:devotees,devotee_id',
            'event_id' => 'nullable|exists:events,event_id',
            'amount' => 'required|numeric|min:1',
            // 'EFT Manual' — portal-only, see storeGuestDonation()'s own identical note.
            // Not required when payment_status is Pledge — see storeGuestDonation()'s
            // identical note on payment_method.
            'payment_mode' => ['required_unless:payment_status,Pledge', 'nullable', 'string', \App\Services\PaymentMethods::rule(['Cash', 'Bank Transfer', 'Cheque', 'EFT Terminal', 'EFT Manual'])],
            'transaction_id' => 'nullable|string|max:100',
            'purpose' => 'nullable|string|max:255',
            'remarks' => 'nullable|string|max:2000',
            'donation_date' => 'required|date',
            'selections_json' => 'nullable|string',
            'payment_status' => 'nullable|string|in:Paid,Pending,Pledge',
            // Set only when payment_mode is EFT Terminal — links this donation back to its
            // Linkly accreditation ledger row (see linkLedgerToDonation()).
            'linkly_session_id' => 'nullable|string|max:64',
        ]);

        try {
            $donationId = DB::table('donations')->insertGetId([
                'devotee_id' => $validated['devotee_id'],
                'event_id' => $validated['event_id'] ?? null,
                'amount' => $validated['amount'],
                'payment_method' => $validated['payment_mode'] ?? null,
                'payment_status' => $validated['payment_status'] ?? 'Paid',
                'source_channel' => \App\Services\TransactionChannel::resolve(),
                'transaction_id' => ($validated['transaction_id'] ?? '') !== '' ? $validated['transaction_id'] : 'OFFLINE-' . strtoupper(uniqid()),
                // 'purpose' carries the selected event donation option(s) when the admin
                // picked from an event's tiers; 'remarks' stays the free-text note either way.
                'purpose' => $validated['purpose'] ?? null,
                'remarks' => $validated['remarks'] ?? 'Manually recorded donation',
                'donation_date' => $validated['donation_date'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->saveDonationSelections('devotee', $donationId, $validated['selections_json'] ?? null);
            $this->linkLedgerToDonation($validated['linkly_session_id'] ?? null, 'devotee', $donationId);

            // Partial Pledge Payments — see insertGuestDonationRecord()'s identical note.
            if (($validated['payment_status'] ?? 'Paid') !== 'Pledge') {
                DonationPaymentService::recordPayment('devotee', $donationId, [
                    'amount' => $validated['amount'],
                    'payment_method' => $validated['payment_mode'] ?? null,
                    'payment_status' => ($validated['payment_status'] ?? 'Paid') === 'Paid' ? 'Completed' : ($validated['payment_status'] ?? 'Paid'),
                    'transaction_id' => $validated['transaction_id'] ?? null,
                    'received_at' => now(),
                ]);
            }

            $devoteeUser = DB::table('devotees')
                ->join('users', 'devotees.user_id', '=', 'users.id')
                ->where('devotees.devotee_id', $validated['devotee_id'])
                ->select('users.name', 'users.email', 'users.mobile')
                ->first();

            $receiptPayload = [
                'donor_name' => $devoteeUser->name ?? 'Devotee',
                'donor_email' => $devoteeUser->email ?? null,
                'donor_mobile' => $devoteeUser->mobile ?? null,
                'amount' => $validated['amount'],
                'payment_method' => $validated['payment_mode'] ?? null,
                'purpose' => $validated['remarks'] ?? 'General Temple Fund',
                'event_id' => $validated['event_id'] ?? null,
                'donation_date' => $validated['donation_date'],
                'transaction_id' => $validated['transaction_id'] ?? null,
                'receipt_number' => DonationReceiptService::receiptNumber('D', $donationId),
            ];
            // A Pledge has no payment yet — same "not finalised" notice as Pending rather
            // than a completed-donation receipt.
            if (in_array($validated['payment_status'] ?? 'Paid', ['Pending', 'Pledge'], true)) {
                DonationReceiptService::sendPendingNotice($receiptPayload);
            } else {
                DonationReceiptService::send($receiptPayload);
            }

            $paymentModeLabel = $validated['payment_mode'] ?? 'Pledge, no payment method';
            AuditLogService::log(
                "Recorded devotee donation of {$validated['amount']} ({$paymentModeLabel})",
                null,
                $validated['event_id'] ?? null
            );

            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'Devotee donation recorded successfully.']);
            }
            return redirect()->back()->with('success', 'Devotee donation recorded successfully.');
        } catch (\Exception $e) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Failed to record donation: ' . $e->getMessage()], 500);
            }
            return redirect()->back()->with('error', 'Failed to record donation: ' . $e->getMessage())->withInput();
        }
    }

    /**
     * The URI Linkly posts async notifications back to for a session — {{type}} is reliably
     * substituted by Linkly, but {{sessionId}} is not (confirmed against real webhook
     * traffic — it can arrive as the literal, unsubstituted string), so the URL never carries
     * it at all; linklyWebhook() resolves the session id from the postback body instead. Uses
     * url() rather than route() because route() URL-encodes parameters, which would mangle
     * the "{{"/"}}" braces into something Linkly's template substitution wouldn't recognise.
     */
    private function eftNotificationUri(): string
    {
        return url('/admin/eft/webhook/{{type}}');
    }

    /**
     * Drives a purchase transaction on the paired EFT terminal — called by the POS page
     * before the donation is ever saved. The donor details are captured here too (in the
     * ledger row's meta, not yet as a real donation) purely so pollEftCharge() can recover
     * and save the donation on its own if the browser never gets the chance to (a crash, a
     * refresh, or the Cancel-button incident this was added after — see
     * createDonationFromApprovedPurchase()). The normal path still has the browser call
     * storeGuestDonation() itself once it sees an approved result; that call is idempotent
     * against this fallback via linkLedgerToDonation()'s own "already linked?" check.
     */
    public function startEftCharge(Request $request)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        $recordTypeInput = $request->input('record_type', 'donation');
        $recordType = in_array($recordTypeInput, ['ticket_order', 'pooja_booking', 'event_ticket_order'], true) ? $recordTypeInput : 'donation';

        if ($recordType === 'event_ticket_order') {
            // Event tickets (see App\Services\EventTicketService) — counter staff of that
            // event may sell them; nothing here touches the donation tables.
            $ticketEvent = \App\Models\Event::find($request->input('event_id'));
            if (!$ticketEvent || !\App\Services\EventTicketAccess::canSell($ticketEvent, $user, $activeRole)) {
                return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
            }
        } elseif ($recordType === 'ticket_order') {
            // Tickets are a standalone module (not tied to an Event) — its own permission
            // resource, not canRecordDonation()'s event-scoped check. A Ticket Controller has
            // no RolePermission grid entries at all (mirroring Event Coordinator), so they're
            // authorised here via TicketControllerLevel instead, same as canUseEftTerminal().
            $ticketAuthorised = $user && (
                RolePermission::can($activeRole, 'tickets', 'add')
                || ($activeRole === 'Ticket Controller' && TicketControllerLevel::atLeast(TicketControllerLevel::of($user->id), 'entry'))
            );
            if (!$ticketAuthorised) {
                return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
            }
        } elseif ($recordType === 'pooja_booking') {
            // Same grid resource/action Pooja Portal/Ticket POS's own Create Booking modal
            // already gates on (see BookingController::store()).
            if (!$user || !(RolePermission::can($activeRole, 'bookings', 'add') || RolePermission::can($activeRole, 'bookings', 'edit'))) {
                return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
            }
        } elseif (!$user || !$this->canRecordDonation($user, $activeRole, $request->input('event_id'))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }
        if ($recordType === 'donation' && !$request->filled('edit_donation_id') && ($off = $this->donationsOffResponse($request, true))) {
            return $off;
        }

        $validated = $request->validate([
            // Admin-configurable (EFT Terminal Settings) rather than a hardcoded 1 — see
            // App\Services\EftTransactionLimits. Shared by both the Donation POS and Ticket
            // POS, since both start an EFT charge through this same method.
            'amount' => 'required|numeric|min:' . \App\Services\EftTransactionLimits::minimumAmount(),
            // A per-attempt idempotency key the browser generates once and reuses for every
            // retry of the *same* checkout attempt (double-clicking Pay, or resuming after a
            // refresh/network drop) — see the lookup below. A brand new donation attempt
            // always gets a brand new one from the browser.
            'client_ref' => 'required|string|max:64',
            'event_id' => 'nullable|exists:events,event_id',
            // Donor details — not validated as strictly as storeGuestDonation()'s own copy
            // (e.g. event-required email/mobile), since these are only ever used for the
            // server-side recovery fallback; the browser's own storeGuestDonation() call
            // remains the primary path and does the real enforcement.
            'donor_name' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile' => 'nullable|string|max:20',
            'purpose' => 'nullable|string|max:100',
            'purpose_details' => 'nullable|string|max:2000',
            // Partial Pledge Payments at creation — see storeGuestDonation()'s identical field.
            'pledge_amount' => 'nullable|numeric|min:1',
            'is_anonymous' => 'nullable|boolean',
            // Ticket-order fields only.
            'cart_json' => 'nullable|string',
            // Which physical terminal this station is using — lets two stations (e.g. one on
            // the Ticket POS, one on an event's POS) run concurrent sessions on their own
            // paired terminals. Omitted (an old cached page, or a single-terminal deployment)
            // falls back to the registry's default terminal.
            'terminal_id' => 'nullable|integer|exists:eft_terminals,id',
            // Set only when this charge is completing an existing Pending guest donation
            // (reached via the Current Period Transactions pane's own pending-donation link)
            // rather than recording a brand new one — see createDonationIfApprovedPurchaseUnrecorded()'s
            // own branch on this, which updates that row instead of inserting a new one.
            'edit_donation_id' => 'nullable|integer|exists:donations_without_logins,id',
            // Pooja-booking fields only — loosely validated here (same reasoning as the
            // donor fields above: this is only used for the server-side creation-on-approval
            // path, see BookingController::createBookingFromLedgerMeta()). The real
            // validation lives in BookingService::create() itself.
            'pooja_id' => 'nullable|exists:poojas,pooja_id',
            'custom_pooja' => 'nullable|boolean',
            'custom_pooja_label' => 'nullable|string|max:255',
            'custom_fee' => 'nullable|numeric|min:0',
            'booking_date' => 'nullable|date',
            'booking_time' => 'nullable|string',
            'priest_option' => 'nullable|in:auto,preferred',
            'preferred_priest_id' => 'nullable|exists:priests,priest_id',
            'devotee_name' => 'nullable|string|max:255',
            'devotee_mobile' => 'nullable|string|max:20',
            'devotee_email' => 'nullable|email|max:255',
            'participant_details' => 'nullable|string|max:2000',
            // Paying a booking that already exists (confirmed, awaiting payment) rather than
            // creating one on approval — see BookingController::createBookingFromLedgerMeta().
            'existing_booking_id' => 'nullable|integer|exists:pooja_bookings,booking_id',
        ]);

        // Event tickets: the amount is always the server's own price for the cart.
        if ($recordType === 'event_ticket_order') {
            try {
                $validated['amount'] = \App\Services\EventTicketCounter::quoteForCharge($ticketEvent, $validated['cart_json'] ?? '');
            } catch (\RuntimeException $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
        }

        // The amount for an existing booking is the booking's own total, never the browser's.
        if ($recordType === 'pooja_booking' && !empty($validated['existing_booking_id'])) {
            $existingBooking = \App\Models\Booking::find($validated['existing_booking_id']);
            if (!$existingBooking || $existingBooking->booking_status !== 'Confirmed' || $existingBooking->payment_status === 'Paid') {
                return response()->json(['success' => false, 'message' => 'This booking is not waiting for payment.'], 422);
            }
            $validated['amount'] = (float) $existingBooking->total_amount;
        }

        $terminal = EftTerminal::resolveOrDefault($validated['terminal_id'] ?? null);
        if (!$terminal) {
            return response()->json(['success' => false, 'message' => 'No EFT terminal is configured yet.'], 422);
        }

        // Resume-in-place: if this exact attempt already has a non-final Linkly session
        // (started moments ago, then the browser refreshed or the operator clicked Pay
        // again before the first click's request even finished), hand back that same
        // session instead of starting a second one on the terminal. This is the mechanism
        // behind both "protect against double-clicking Pay" and safe recovery after a
        // browser/network interruption (Linkly Core Payments requirement) — never blindly
        // start a new payment for a checkout attempt that might already be in flight.
        $existing = LinklyTransaction::where('client_ref', $validated['client_ref'])
            ->where('txn_type', 'purchase')
            ->whereNotIn('status', LinklyTransaction::TERMINAL_STATUSES)
            ->latest('id')
            ->first();
        if ($existing && $existing->linkly_session_id) {
            return response()->json([
                'success' => true,
                'message' => 'Resuming existing transaction.',
                'session_id' => $existing->linkly_session_id,
                'resumed' => true,
            ]);
        }

        // Never let a second, genuinely different checkout attempt start on a terminal that
        // already has one in flight — one physical/virtual PIN pad can only actually be
        // running one transaction at a time, and sending it a second one concurrently is
        // exactly what produces Linkly-side "offline"/auto-cancelled/cross-wired results
        // rather than a clean rejection here. Scoped to the last ~3 minutes (Linkly's own
        // transaction window, same threshold pollEftCharge() uses to call a stuck one
        // "unknown") so a genuinely abandoned/stale row from much earlier never blocks new
        // use of the terminal forever.
        $terminalBusy = LinklyTransaction::where('eft_terminal_id', $terminal->id)
            ->where('txn_type', 'purchase')
            ->whereNotIn('status', LinklyTransaction::TERMINAL_STATUSES)
            ->where('created_at', '>=', now()->subSeconds(200))
            ->exists();
        if ($terminalBusy) {
            return response()->json([
                'success' => false,
                'message' => "\"{$terminal->label}\" already has a payment in progress on another screen — wait for it to finish (or check its status) before starting another on this terminal.",
            ], 409);
        }

        $txnRef = 'EFT' . now()->format('mdHis') . rand(100, 999);

        $result = LinklyEftService::startPurchase(
            $terminal,
            (float) $validated['amount'],
            $txnRef,
            Setting::get('currency_code', 'AUD'),
            $this->eftNotificationUri(),
            $user->id,
            $user->name
        );

        if ($result['success']) {
            if ($recordType === 'event_ticket_order') {
                $meta = \App\Services\EventTicketCounter::ledgerMeta($ticketEvent, $validated, $user->id);
            } elseif ($recordType === 'ticket_order') {
                $meta = [
                    'record_type' => 'ticket_order',
                    'cart' => json_decode($validated['cart_json'] ?? '[]', true) ?: [],
                    'customer_name' => $validated['donor_name'] ?? null,
                    'email' => $validated['email'] ?? null,
                    'mobile' => $validated['mobile'] ?? null,
                ];
            } elseif ($recordType === 'pooja_booking') {
                // Custom Pooja resolves to the permanent anchor catalog row here (not
                // trusted from the client) — same server-side resolution
                // BookingController::store() already does for the non-EFT path.
                $isCustomBooking = (bool) ($validated['custom_pooja'] ?? false);
                $poojaId = $isCustomBooking ? (int) Setting::get('custom_pooja_id') : ($validated['pooja_id'] ?? null);

                $meta = [
                    'record_type' => 'pooja_booking',
                    'pooja_id' => $poojaId,
                    'custom_pooja_label' => $isCustomBooking ? ($validated['custom_pooja_label'] ?? null) : null,
                    'custom_fee' => $isCustomBooking ? ($validated['custom_fee'] ?? null) : null,
                    'booking_date' => $validated['booking_date'] ?? null,
                    'booking_time' => $validated['booking_time'] ?? null,
                    'priest_option' => $validated['priest_option'] ?? 'auto',
                    'preferred_priest_id' => $validated['preferred_priest_id'] ?? null,
                    'devotee_name' => $validated['devotee_name'] ?? null,
                    'devotee_mobile' => $validated['devotee_mobile'] ?? null,
                    'devotee_email' => $validated['devotee_email'] ?? null,
                    'participant_details' => $validated['participant_details'] ?? null,
                    'existing_booking_id' => $validated['existing_booking_id'] ?? null,
                    'created_by_role' => $activeRole,
                    'created_by_user_id' => $user->id,
                ];
            } else {
                $meta = [
                    'record_type' => 'donation',
                    'donor_name' => $validated['donor_name'] ?? null,
                    'email' => $validated['email'] ?? null,
                    'mobile' => $validated['mobile'] ?? null,
                    'purpose' => $validated['purpose'] ?? null,
                    'purpose_details' => $validated['purpose_details'] ?? null,
                    'is_anonymous' => (bool) ($validated['is_anonymous'] ?? false),
                    'edit_donation_id' => $validated['edit_donation_id'] ?? null,
                    'pledge_amount' => $validated['pledge_amount'] ?? null,
                ];
            }

            LinklyTransaction::create([
                'pos_txn_ref' => $txnRef,
                'client_ref' => $validated['client_ref'],
                'linkly_session_id' => $result['session_id'],
                'txn_type' => 'purchase',
                // Event ticket charges keep event_id off the ledger row (it's in meta) so they
                // never show up among the event's donation EFT transactions.
                'event_id' => $recordType === 'event_ticket_order' ? null : ($validated['event_id'] ?? null),
                'eft_terminal_id' => $terminal->id,
                'amount' => $validated['amount'],
                'currency_code' => Setting::get('currency_code', 'AUD'),
                'status' => 'initiated',
                'source_channel' => \App\Services\TransactionChannel::resolve(),
                'initiated_by' => $user->id,
                'meta' => $meta,
            ]);
        }

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    public function pollEftCharge(Request $request, string $sessionId)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        if (!$user || !$this->canUseEftTerminal($user, $activeRole, $request->input('event_id'))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $terminal = $this->resolveTerminalForSession($sessionId);
        if (!$terminal) {
            return response()->json(['success' => false, 'message' => 'No EFT terminal is configured yet.'], 422);
        }

        $result = LinklyEftService::pollTransaction($sessionId, $terminal);
        $this->syncLedgerFromPoll($sessionId, $result);
        $this->markDonationCancelledIfRefundJustApproved($sessionId, $result);
        $result['donation_id'] = $this->createDonationIfApprovedPurchaseUnrecorded($sessionId, $result);

        // A transaction that's been neither approved/declined/cancelled nor failed for far
        // longer than Linkly's own ~3-minute transaction window is genuinely UNKNOWN, not
        // safely assumable as declined — Linkly may have charged the card without us ever
        // hearing back. Reporting it as 'unknown' (rather than endlessly 'in_progress' or,
        // worse, guessing 'declined') stops the browser's auto-poll loop while making clear
        // a fresh Purchase must not be started for the same order without checking first.
        if (!$result['done']) {
            $txn = LinklyTransaction::where('linkly_session_id', $sessionId)->first();
            if ($txn && !$txn->isTerminal() && $txn->created_at->diffInSeconds(now()) > 200) {
                $txn->update(['status' => 'unknown']);
                $result['payment_status'] = 'unknown';
                $result['done'] = true;
                $result['success'] = null;
                $result['message'] = 'No final result was received from the terminal in time. Check the terminal and the customer\'s bank statement before attempting another charge.';
            }
        }

        return response()->json($result);
    }

    /**
     * Keeps the accreditation ledger (linkly_transactions) in step with what pollTransaction()
     * just found out — called from every poll rather than only once, since a poll can be the
     * first time a terminal outcome is seen. Never overwrites a row that's already reached a
     * terminal status (approved/declined/cancelled/failed): once Linkly has given its final
     * word, a later stray/duplicate poll response must not un-finalise it.
     */
    private function syncLedgerFromPoll(string $sessionId, array $result): void
    {
        $txn = LinklyTransaction::where('linkly_session_id', $sessionId)->first();
        if (!$txn || $txn->isTerminal()) {
            return;
        }

        if (!$result['done']) {
            if ($txn->status !== 'in_progress') {
                $txn->update(['status' => 'in_progress']);
            }
            return;
        }

        $txn->update([
            'status' => $result['payment_status'],
            'response_code' => $result['response_code'] ?? null,
            'response_text' => $result['message'] ?? null,
            'auth_code' => $result['auth_code'] ?? null,
            'rrn' => $result['rrn'] ?? null,
        ]);
    }

    /**
     * Sends a CANCEL key-press to the terminal for an in-progress async transaction — wired
     * to the POS modal's Cancel button so it actually reaches the terminal (e.g. while it's
     * waiting for a card tap or PIN) instead of only dismissing the modal locally. Same
     * authorization as starting/polling the charge; the eventual approved/declined/cancelled
     * outcome still only ever comes from pollEftCharge()'s authoritative GET.
     */
    public function cancelEftCharge(Request $request, string $sessionId)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        if (!$user || !$this->canUseEftTerminal($user, $activeRole, $request->input('event_id'))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        if ($alreadyDone = $this->alreadyTerminalKeyMessage($sessionId)) {
            return response()->json(['success' => false, 'message' => $alreadyDone]);
        }

        $terminal = $this->resolveTerminalForSession($sessionId);
        if (!$terminal) {
            return response()->json(['success' => false, 'message' => 'No EFT terminal is configured yet.'], 422);
        }

        return response()->json(LinklyEftService::cancel($sessionId, $terminal));
    }

    /**
     * A stale button click (the modal briefly showed Cancel/OK/Yes/No/Authorise for a display
     * notification that arrived moments before Linkly actually resolved the transaction) would
     * otherwise reach Linkly and come back with a generic, confusing "the terminal did not
     * accept that" — this checks our own already-synced ledger first (see syncLedgerFromPoll())
     * so a click that's simply too late gets a clear, accurate explanation instead, without a
     * pointless round-trip to a terminal we already know has moved on.
     */
    private function alreadyTerminalKeyMessage(string $sessionId): ?string
    {
        $txn = LinklyTransaction::where('linkly_session_id', $sessionId)->first();
        if ($txn && $txn->isTerminal()) {
            return 'This transaction has already finished (' . $txn->status . ') — no action needed.';
        }
        return null;
    }

    /**
     * A session is permanently tied to whichever terminal opened it (its own posId+secret
     * generated the bearer token Linkly is expecting), so every follow-up action against an
     * existing session — poll, cancel, sendkey, reprint — must resolve the SAME terminal from
     * the ledger row rather than trusting whatever the caller currently has selected. Falls
     * back to the registry's default terminal only for a row that predates this column (or
     * one somehow missing), never for one that's still in flight — an in-flight session with
     * no linked terminal at all shouldn't be possible outside a bug.
     */
    private function resolveTerminalForSession(string $sessionId): ?EftTerminal
    {
        $txn = LinklyTransaction::where('linkly_session_id', $sessionId)->first();
        return $txn?->eftTerminal ?? EftTerminal::default();
    }

    /**
     * Sends an OK/Yes/No/Authorise soft-key press to the terminal for an in-progress
     * transaction — e.g. the operator confirming a signature-required sale on the POS screen
     * rather than only on the terminal itself. Only ever reachable for a key Linkly's own
     * display notification currently flags as available (the POS modal only shows a button
     * for a flagged key in the first place, and this only accepts the small fixed set of
     * semantic names below — never a raw Linkly key code from the client) — same
     * authorization as Cancel/starting/polling the charge.
     */
    public function sendEftKey(Request $request, string $sessionId)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        if (!$user || !$this->canUseEftTerminal($user, $activeRole, $request->input('event_id'))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $validated = $request->validate([
            'key' => 'required|string|in:ok,yes,no,authorise',
        ]);

        if ($alreadyDone = $this->alreadyTerminalKeyMessage($sessionId)) {
            return response()->json(['success' => false, 'message' => $alreadyDone]);
        }

        // Linkly's sendkey codes: "0"=Cancel (see LinklyEftService::cancel()), "1"=Yes/OK,
        // "2"=No, "3"=Authorise — OK and Yes share the same code since the terminal exposes
        // one underlying "accept" action even though the display notification can flag
        // OKKeyFlag and AcceptYesKeyFlag independently depending on the prompt.
        $linklyKey = ['ok' => '1', 'yes' => '1', 'no' => '2', 'authorise' => '3'][$validated['key']];

        $terminal = $this->resolveTerminalForSession($sessionId);
        if (!$terminal) {
            return response()->json(['success' => false, 'message' => 'No EFT terminal is configured yet.'], 422);
        }

        return response()->json(LinklyEftService::sendKey($sessionId, $linklyKey, $terminal));
    }

    /**
     * Links a just-created donation record back to the Linkly ledger row its EFT Terminal
     * payment started — a no-op for every other payment method (no session id is ever sent).
     * This is what makes a refund possible later (payment_method + ledger status are checked
     * from the donation side) and what the accreditation transaction view can use to show
     * "which donation did this Linkly transaction end up recording".
     */
    private function linkLedgerToDonation(?string $sessionId, string $donationType, int $donationId): void
    {
        if (!$sessionId) {
            return;
        }

        // Partial Pledge Payments: the reverse link (donation_payments -> linkly_transactions
        // already exists via DonationPaymentService::recordPayment()'s own
        // linkly_transaction_id field; this is the OTHER direction) — needed so a later
        // refund on this terminal transaction can cancel exactly the payment it paid for,
        // not the whole donation. A no-op for 'ticket_order'/'pooja_booking' (no ledger
        // concept there) since the lookup simply finds nothing. Safe to resolve "the latest
        // payment for this donation" here — this always runs moments after that payment was
        // just created in this same request.
        $payment = \App\Models\DonationPayment::where('donation_type', $donationType)->where('donation_id', $donationId)->latest('id')->first();

        LinklyTransaction::where('linkly_session_id', $sessionId)->update([
            'donation_type' => $donationType,
            'donation_id' => $donationId,
            'donation_payment_id' => $payment?->id,
        ]);
    }

    /**
     * Inserts one guest donation row, sends its receipt, and writes the audit log entry —
     * shared by storeGuestDonation() (the normal path, driven by the browser's own form) and
     * createDonationIfApprovedPurchaseUnrecorded() (the server-side EFT recovery fallback, so
     * the two paths can never drift into recording a donation differently depending on which
     * one happened to save it). $fields matches storeGuestDonation()'s own validated shape;
     * 'selections_json' is deliberately not handled here — the fallback path never has a
     * tiered breakdown to save, only the flat purpose/amount.
     */
    public function insertGuestDonationRecord(array $fields): int
    {
        $status = $fields['payment_status'] ?? 'Paid';
        // Partial Pledge Payments at creation: an optional, separate pledge total — only
        // meaningful when a real payment is actually happening now (a Pending/Pledge row's
        // 'amount' already IS its own total, with nothing paid yet to distinguish it from).
        // Never less than what's actually being paid now; defaults to it when omitted, so
        // every existing caller that never passes pledge_amount keeps behaving exactly as
        // before (pledge total === the one amount paid).
        $isImmediatePayment = !in_array($status, ['Pending', 'Pledge'], true);
        $pledgeTotal = (float) $fields['amount'];
        if ($isImmediatePayment && !empty($fields['pledge_amount'])) {
            $pledgeTotal = max((float) $fields['pledge_amount'], $pledgeTotal);
        }

        $donationId = DB::table('donations_without_logins')->insertGetId([
            'donor_name' => $fields['donor_name'],
            'event_id' => $fields['event_id'] ?? null,
            'email' => $fields['email'] ?? null,
            'mobile' => $fields['mobile'] ?? null,
            'amount' => $pledgeTotal,
            'purpose' => $fields['purpose'],
            'purpose_details' => $fields['purpose_details'] ?? null,
            'payment_method' => $fields['payment_method'] ?? null,
            'payment_status' => $fields['payment_status'] ?? 'Paid',
            'source_channel' => $fields['source_channel'] ?? \App\Services\TransactionChannel::resolve(),
            'transaction_id' => $fields['transaction_id'] ?? null,
            'bank_name' => $fields['bank_name'] ?? null,
            'bank_account_no' => $fields['bank_account_no'] ?? null,
            'bank_ifsc' => $fields['bank_ifsc'] ?? null,
            'bank_branch' => $fields['bank_branch'] ?? null,
            'donation_date' => $fields['donation_date'],
            'is_anonymous' => $fields['is_anonymous'] ?? false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Partial Pledge Payments: the ledger is the source of truth for every payment,
        // old and new — a Pledge correctly gets zero ledger rows (nothing paid yet); any
        // other status gets its one payment recorded immediately (the amount actually paid
        // now, which may be less than $pledgeTotal above), which also recomputes
        // donation_status/the mirrored payment_method/payment_status correctly.
        $payment = null;
        if ($status !== 'Pledge') {
            $payment = DonationPaymentService::recordPayment('guest', $donationId, [
                'amount' => $fields['amount'],
                'payment_method' => $fields['payment_method'] ?? null,
                'payment_status' => $status === 'Paid' ? 'Completed' : $status,
                'transaction_id' => $fields['transaction_id'] ?? null,
                'received_at' => now(),
            ]);
        }

        // A Pledge/Pending donation has no confirmed payment yet — the "not finalised"
        // notice, same as before. Once a real payment has landed, sendForInstallment()
        // itself decides between the full "fully paid" receipt and the running-total
        // partial-payment receipt depending on whether $pledgeTotal is now fully covered —
        // this is also what makes a same-amount (non-partial) creation behave exactly as it
        // always has (outstanding resolves to 0, so the full receipt still goes out).
        if (in_array($status, ['Pending', 'Pledge'], true)) {
            DonationReceiptService::sendPendingNotice([
                'donor_name' => $fields['donor_name'],
                'donor_email' => $fields['email'] ?? null,
                'donor_mobile' => $fields['mobile'] ?? null,
                'amount' => $pledgeTotal,
                'payment_method' => $fields['payment_method'] ?? null,
                'purpose' => $fields['purpose_details'] ?? $fields['purpose'],
                'event_id' => $fields['event_id'] ?? null,
                'donation_date' => $fields['donation_date'],
                'transaction_id' => $fields['transaction_id'] ?? null,
                'receipt_number' => DonationReceiptService::receiptNumber('G', $donationId),
            ]);
        } elseif ($payment) {
            DonationReceiptService::sendForInstallment('guest', $payment);
        }

        $paymentMethodLabel = $fields['payment_method'] ?? 'Pledge, no payment method';
        $pledgeNote = $pledgeTotal > (float) $fields['amount'] ? ", pledging {$pledgeTotal} total" : '';
        AuditLogService::log(
            "Recorded guest donation of {$fields['amount']} from {$fields['donor_name']} ({$paymentMethodLabel}){$pledgeNote}",
            null,
            $fields['event_id'] ?? null
        );

        return $donationId;
    }

    /**
     * Server-side safety net: if an EFT Terminal purchase is confirmed approved but its
     * ledger row still has no linked donation (the browser never got the chance to call
     * storeGuestDonation() itself — a crash, a refresh, or the exact Cancel-button incident
     * this was added after, where the terminal completed the charge after the browser had
     * already stopped watching), save the donation here instead, from the donor details
     * captured at startEftCharge() time. Runs on every poll (including a manual "Check
     * Status" click from the EFTPOS pane — same endpoint), not just the browser's own
     * auto-poll loop, so a charged card is never left unrecorded regardless of how the
     * approval is discovered. Returns the donation id (existing or newly created), or null if
     * there's nothing to do or nothing usable to create from.
     */
    private function createDonationIfApprovedPurchaseUnrecorded(string $sessionId, array $result): ?int
    {
        if (!($result['done'] && $result['success'])) {
            return null;
        }

        $txn = LinklyTransaction::where('linkly_session_id', $sessionId)->where('txn_type', 'purchase')->first();
        if (!$txn) {
            return null;
        }
        if ($txn->donation_id) {
            return $txn->donation_id;
        }

        $meta = $txn->meta ?? [];
        $transactionRef = $result['rrn'] ?: ($result['auth_code'] ?: $txn->pos_txn_ref);

        if (($meta['record_type'] ?? 'donation') === 'event_ticket_order') {
            $orderId = \App\Services\EventTicketCounter::createFromLedgerMeta($meta, $transactionRef);
            if ($orderId) {
                LinklyTransaction::where('linkly_session_id', $sessionId)->update(['donation_type' => 'event_ticket_order', 'donation_id' => $orderId]);
            }
            return $orderId;
        }

        if (($meta['record_type'] ?? 'donation') === 'ticket_order') {
            if (empty($meta['cart'])) {
                return null;
            }
            $orderId = app(\App\Http\Controllers\TicketController::class)->createOrderFromLedgerMeta($meta, $transactionRef, $txn->source_channel);
            if ($orderId) {
                $this->linkLedgerToDonation($sessionId, 'ticket_order', $orderId);
            }
            return $orderId;
        }

        if (($meta['record_type'] ?? 'donation') === 'pooja_booking') {
            $bookingId = app(\App\Http\Controllers\BookingController::class)->createBookingFromLedgerMeta($meta, $transactionRef);
            if ($bookingId) {
                $this->linkLedgerToDonation($sessionId, 'pooja_booking', $bookingId);
            }
            return $bookingId;
        }

        // Completing an existing Pending/Pledge/Partially Paid donation (reached via the
        // Current Period Transactions pane's own pending-donation link, or the POS's own
        // Pending Transactions popup) records this charge as one installment against it
        // (Partial Pledge Payments) instead of overwriting the donation row outright —
        // mirrors the browser's own normal-path call (see completeGuestPendingPayment()),
        // which branches the exact same way. allowOverage: see
        // CbaSciController::createRecordIfApprovedAndUnrecorded()'s identical note.
        if (!empty($meta['edit_donation_id'])) {
            $editDonationId = (int) $meta['edit_donation_id'];
            $payment = DonationPaymentService::recordPayment('guest', $editDonationId, [
                'amount' => $txn->amount,
                'payment_method' => 'EFT Terminal',
                'payment_status' => 'Completed',
                'transaction_id' => $transactionRef,
                'linkly_transaction_id' => $txn->id,
            ], true);
            $this->linkLedgerToDonation($sessionId, 'guest', $editDonationId);
            // wasRecentlyCreated: recordPayment()'s own idempotency guard (matching
            // transaction_id) can return an already-existing payment rather than a fresh
            // one if this fallback and the browser's own completeGuestPendingPayment() call
            // both ever reach here for the same approval — only send the receipt once.
            if ($payment->wasRecentlyCreated) {
                DonationReceiptService::sendForInstallment('guest', $payment);
            }

            return $editDonationId;
        }

        if (empty($meta['donor_name'])) {
            // Nothing was captured to create from (e.g. an older transaction from before this
            // fallback existed) — leave it to the browser's own storeGuestDonation() call.
            return null;
        }

        $donationId = $this->insertGuestDonationRecord([
            'donor_name' => $meta['donor_name'],
            'event_id' => $txn->event_id,
            'email' => $meta['email'] ?? null,
            'mobile' => $meta['mobile'] ?? null,
            'amount' => $txn->amount,
            // 'Event Donation' — not 'General Donation' — is this app's one sentinel for
            // "no specific donation option/tier was chosen" (see $this->display_option's own
            // "!== 'Event Donation'" check a few lines up in this file, and the browser's own
            // normal-path purposeValue default in event-pos-donation.blade.php): keeping
            // every fallback on that same string is what makes a donation recovered here
            // (the browser never got the chance to save it itself) display identically to one
            // the browser saved normally, instead of showing a literal "General Donation"
            // label the ordinary path would have shown blank.
            // ?? (not ?:) first — `$meta['purpose']` not existing at all (an older ledger
            // row from before 'purpose' was even captured) would otherwise raise an
            // "Undefined array key" warning, since unlike ??, ?: still evaluates the
            // left-hand lookup itself before falling back.
            'purpose' => ($meta['purpose'] ?? '') ?: 'Event Donation',
            'purpose_details' => $meta['purpose_details'] ?? null,
            'payment_method' => 'EFT Terminal',
            'payment_status' => 'Paid',
            // Carries the channel captured when the charge actually started (this recovery
            // path can run from a poll with no "current" request of its own to resolve from).
            'source_channel' => $txn->source_channel,
            'transaction_id' => $transactionRef,
            'donation_date' => now()->toDateString(),
            'is_anonymous' => (bool) ($meta['is_anonymous'] ?? false),
            'pledge_amount' => $meta['pledge_amount'] ?? null,
        ]);
        $this->linkLedgerToDonation($sessionId, 'guest', $donationId);

        return $donationId;
    }

    /**
     * "event-coordinator-admin" level for a specific event — Admin/Committee (via the
     * existing "events" edit grant) or an Event Coordinator at 'admin' level for this event.
     * Gates every EFTPOS management action (pairing, Logon, Refund, Reprint) the same way
     * EventConsoleController::show() gates the console's own Settings/Coordinators/Logs
     * panes, since these are exactly that same admin tier of the event console — never a
     * pos-entry/general-entry level user, per Linkly's Core Payments refund-authorisation
     * requirement.
     */
    private function canManageEftForEvent($user, ?string $activeRole, $eventId): bool
    {
        if ($activeRole === 'Admin' || RolePermission::can($activeRole, 'events', 'edit')) {
            return true;
        }

        if ($activeRole === 'Event Coordinator' && $eventId) {
            return EventCoordinatorLevel::atLeast(EventCoordinatorLevel::of((int) $eventId, $user->id), 'admin');
        }

        return false;
    }

    /**
     * Starts a refund for a completed EFT Terminal purchase. Gated to event-admin level,
     * never pos-entry/general-entry — Core Payments requires refunds to be protected from
     * unauthorised use, enforced here server-side regardless of what any UI shows. Runs
     * through the same async start+poll+modal flow as a purchase (see startEftCharge()/
     * pollEftCharge()) since a refund is a real terminal transaction, not a database edit.
     */
    public function refundEftCharge(Request $request, $eventId, int $transactionId)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        $original = LinklyTransaction::find($transactionId);
        if (!$original || $original->txn_type !== 'purchase') {
            return response()->json(['success' => false, 'message' => 'Original transaction not found.'], 404);
        }

        if (!$this->canManageEftForEvent($user, $activeRole, $original->event_id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        if ($original->status !== 'approved') {
            return response()->json(['success' => false, 'message' => 'Only an approved purchase can be refunded.'], 422);
        }

        // Duplicate-refund protection: block a second attempt while one is already in
        // flight or has already succeeded for this same purchase.
        $alreadyRefunded = LinklyTransaction::where('original_transaction_id', $original->id)
            ->whereIn('status', ['initiated', 'in_progress', 'approved'])
            ->exists();
        if ($alreadyRefunded) {
            return response()->json(['success' => false, 'message' => 'This transaction has already been refunded, or a refund is already in progress.'], 422);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01|max:' . (float) $original->amount,
            'client_ref' => 'required|string|max:64',
        ]);

        $refundTxnRef = 'RFD' . now()->format('mdHis') . rand(100, 999);

        // A refund must return through the SAME terminal that took the original payment —
        // never a terminal the caller happens to have selected right now.
        $terminal = $original->eftTerminal ?? EftTerminal::default();
        if (!$terminal) {
            return response()->json(['success' => false, 'message' => 'No EFT terminal is configured yet.'], 422);
        }

        $result = LinklyEftService::startRefund(
            $terminal,
            (float) $validated['amount'],
            $refundTxnRef,
            $original->pos_txn_ref,
            $original->currency_code ?? Setting::get('currency_code', 'AUD'),
            $this->eftNotificationUri(),
            $user->id,
            $user->name
        );

        if ($result['success']) {
            LinklyTransaction::create([
                'pos_txn_ref' => $refundTxnRef,
                'client_ref' => $validated['client_ref'],
                'linkly_session_id' => $result['session_id'],
                'txn_type' => 'refund',
                'event_id' => $original->event_id,
                'eft_terminal_id' => $terminal->id,
                'donation_type' => $original->donation_type,
                'donation_id' => $original->donation_id,
                // Carried over so markDonationCancelledIfRefundJustApproved() can cancel
                // exactly the payment this refund is for, not the whole donation.
                'donation_payment_id' => $original->donation_payment_id,
                'amount' => $validated['amount'],
                'currency_code' => $original->currency_code,
                'status' => 'initiated',
                'source_channel' => \App\Services\TransactionChannel::resolve(),
                'original_transaction_id' => $original->id,
                'initiated_by' => $user->id,
                'authorised_by' => $user->id,
            ]);
        }

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Marks the underlying donation row 'Cancelled' once a refund transaction is confirmed
     * approved — called from pollEftCharge() right after syncLedgerFromPoll(), so the
     * temple's own totals (which only ever sum payment_status = 'Paid') stop counting it
     * without needing a separate admin step. Uses the existing 'Cancelled' status (already
     * used for a cancelled/reversed Stripe payment — see manageDonations()'s
     * "Cancelled/Failed (excluded)" handling) rather than inventing a new 'Refunded' value,
     * since 'Refunded' isn't in updateDevoteeDonation()/updateGuestDonation()'s allowed
     * payment_status list and would reject a later manual edit. Only ever runs on the
     * authoritative polled result, same "never decide from DisplayText" rule as every other
     * status change here.
     */
    private function markDonationCancelledIfRefundJustApproved(string $sessionId, array $result): void
    {
        if (!($result['done'] && $result['success'])) {
            return;
        }

        $txn = LinklyTransaction::where('linkly_session_id', $sessionId)->where('txn_type', 'refund')->first();
        if (!$txn || !$txn->donation_type || !$txn->donation_id) {
            return;
        }

        // Partial Pledge Payments: see CbaSciController::markDonationCancelledIfRefundJustApproved()'s
        // identical note — cancel only the ONE payment this refund is for, not the whole
        // donation, so a pledge paid in several installments keeps its OTHER ones intact.
        if (in_array($txn->donation_type, ['devotee', 'guest'], true) && $txn->donation_payment_id) {
            $payment = \App\Models\DonationPayment::find($txn->donation_payment_id);
            if ($payment) {
                \App\Services\DonationPaymentService::cancelPayment($payment, 'Refunded');
                return;
            }
        }

        if ($txn->donation_type === 'event_ticket_order') {
            \App\Services\EventTicketCounter::markRefundedFromTerminal((int) $txn->donation_id, (float) $txn->amount);
            return;
        }

        $table = match ($txn->donation_type) {
            'devotee' => 'donations',
            'ticket_order' => 'ticket_orders',
            default => 'donations_without_logins',
        };
        if (in_array($txn->donation_type, ['devotee', 'guest'], true)) {
            Log::warning("Linkly refund approved for {$txn->donation_type}:{$txn->donation_id} with no donation_payment_id anchor — falling back to cancelling the whole donation row.");
        }
        DB::table($table)->where('id', $txn->donation_id)->update(['payment_status' => 'Cancelled', 'updated_at' => now()]);
    }

    /**
     * Logs on to the paired terminal — confirms it's reachable/configured without moving any
     * money. Same event-admin authorization as Refund/pairing. Plain POST-redirect (not the
     * async modal flow) since a Logon resolves immediately, matching the console's existing
     * Settings/Coordinators forms.
     */
    public function logonLinkly(Request $request, int $eventId)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        if (!$this->canManageEftForEvent($user, $activeRole, $eventId)) {
            abort(403, 'Unauthorized access.');
        }

        $validated = $request->validate(['terminal_id' => 'nullable|integer|exists:eft_terminals,id']);
        $terminal = EftTerminal::resolveOrDefault($validated['terminal_id'] ?? null);
        if (!$terminal) {
            return redirect()->back()->with('error', 'No EFT terminal is configured yet.');
        }

        $result = LinklyEftService::logon($terminal);

        LinklyTransaction::create([
            'pos_txn_ref' => 'LGN' . now()->format('mdHis') . rand(100, 999),
            'txn_type' => 'logon',
            'event_id' => $eventId,
            'eft_terminal_id' => $terminal->id,
            'status' => $result['success'] ? 'approved' : 'failed',
            'response_text' => $result['message'],
            'initiated_by' => $user->id,
            'authorised_by' => $user->id,
        ]);

        AuditLogService::log('Linkly terminal Logon (' . $terminal->label . '): ' . $result['message'], null, $eventId);

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Reprints the acquirer/EFTPOS receipt for a completed session. Same event-admin
     * authorization as Refund/Logon/pairing. Resolves the terminal from the session's own
     * ledger row — a reprint is against a specific past transaction, not a terminal the
     * caller currently has selected.
     */
    public function reprintEftReceipt(Request $request, int $eventId, string $sessionId)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        if (!$this->canManageEftForEvent($user, $activeRole, $eventId)) {
            abort(403, 'Unauthorized access.');
        }

        $terminal = $this->resolveTerminalForSession($sessionId);
        if (!$terminal) {
            return redirect()->back()->with('error', 'No EFT terminal is configured yet.');
        }

        $result = LinklyEftService::reprintReceipt($sessionId, $terminal);
        AuditLogService::log('Linkly receipt reprint requested for session ' . $sessionId . ': ' . $result['message'], null, $eventId);

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * (Re)pairs one terminal from the registry, from inside an event-admin's own console —
     * same underlying pairing action as LinklyController::pair() (the Settings-page, Admin-
     * only entry point, which manages the registry itself), just reachable by an event-admin
     * coordinator too and returning back to the console instead of Settings. Any registered
     * terminal can be paired from here (the console shows every terminal's status), so this
     * intentionally doesn't scope anything to $eventId beyond deciding who's allowed to
     * trigger it — one physical/virtual PIN pad is never "owned" by a single event.
     */
    public function pairEftFromConsole(Request $request, int $eventId)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        if (!$this->canManageEftForEvent($user, $activeRole, $eventId)) {
            abort(403, 'Unauthorized access.');
        }

        $validated = $request->validate([
            'pair_code' => 'required|string|max:10',
            'terminal_id' => 'required|integer|exists:eft_terminals,id',
        ]);
        $terminal = EftTerminal::find($validated['terminal_id']);

        $result = LinklyEftService::pair($validated['pair_code'], $terminal);
        AuditLogService::log('EFT terminal pairing ' . ($result['success'] ? 'succeeded' : 'failed') . " (from event console, terminal: {$terminal->label})", null, $eventId);

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Receives Linkly's postback notifications for an in-progress async transaction — the
     * PIN pad's live display prompts ("ENTER PIN", etc.) — so pollEftCharge() has something
     * to hand the browser. Not behind the usual admin auth (Linkly itself calls this, not a
     * logged-in browser) — authenticated instead by the bearer token startEftCharge()
     * generated for this specific session, and exempted from CSRF in bootstrap/app.php the
     * same way the Stripe webhook is.
     *
     * Two confirmed-against-real-traffic quirks this works around:
     * - Linkly's own {{sessionId}} URI template placeholder does not reliably get
     *   substituted (it can arrive as the literal string "{{sessionId}}"), unlike {{type}}
     *   which does — so the session id is always read from the postback body's own
     *   "SessionId" field instead of trusted from the URL.
     * - The postback body uses PascalCase field names ("Response", "DisplayText",
     *   "CancelKeyFlag"), unlike the lowercase camelCase used by the direct GET/POST API
     *   responses handled in LinklyEftService::pollTransaction() — these are two genuinely
     *   different casings from the same provider, not a typo.
     */
    public function linklyWebhook(Request $request)
    {
        $sessionId = $request->input('SessionId') ?? $request->input('sessionId');
        $responseType = $request->input('ResponseType') ?? $request->input('responseType');

        if (!$sessionId || !$responseType) {
            return response()->json(['message' => 'Malformed notification.'], 400);
        }

        if (!LinklyEftService::verifyWebhookToken($sessionId, $request->bearerToken())) {
            return response()->json(['message' => 'Invalid or expired session.'], 401);
        }

        if ($responseType === 'display') {
            $displayResponse = $request->input('Response') ?? $request->input('response') ?? [];
            $lines = $displayResponse['DisplayText'] ?? $displayResponse['displayText'] ?? [];
            $flags = [
                'cancel' => (bool) ($displayResponse['CancelKeyFlag'] ?? $displayResponse['cancelKeyFlag'] ?? false),
                'ok' => (bool) ($displayResponse['OKKeyFlag'] ?? $displayResponse['okKeyFlag'] ?? false),
                'yes' => (bool) ($displayResponse['AcceptYesKeyFlag'] ?? $displayResponse['acceptYesKeyFlag'] ?? false),
                'no' => (bool) ($displayResponse['DeclineNoKeyFlag'] ?? $displayResponse['declineNoKeyFlag'] ?? false),
                'authorise' => (bool) ($displayResponse['AuthoriseKeyFlag'] ?? $displayResponse['authoriseKeyFlag'] ?? false),
            ];
            $cleanedLines = LinklyEftService::cleanDisplayLines(is_array($lines) ? $lines : []);
            LinklyEftService::recordDisplay($sessionId, is_array($lines) ? $lines : [], $flags);

            // Deliberately logs only the cleaned display text, never the raw postback body —
            // a "transaction"/"receipt" postback (unlike "display") can carry card data
            // (PAN, track2), so nothing from this webhook is ever logged wholesale.
            Log::info('Linkly display notification', ['session_id' => $sessionId, 'display' => $cleanedLines]);
        } elseif (in_array(strtolower((string) $responseType), ['receipt', 'receiptresponse', 'receiptevent'], true)) {
            // The exact wire value for a receipt notification's ResponseType isn't confirmed
            // against real traffic the way "display" was — Linkly's own C# SDK calls its
            // internal wrapper type "ReceiptResponse" and the accreditation script calls the
            // test "ReceiptEvent", neither of which is necessarily the literal string sent
            // over the wire, so this matches case-insensitively against every name that's
            // been seen anywhere rather than gambling on one. Never used to decide
            // payment_status — kept only for the accreditation pane's Reprint/receipt
            // evidence. recordReceipt() masks any run of digits long enough to be a PAN
            // before anything is cached, and nothing here is ever logged wholesale (same
            // "never log raw postback body" rule as above).
            $receiptResponse = $request->input('Response') ?? $request->input('response') ?? [];
            $lines = $receiptResponse['ReceiptText'] ?? $receiptResponse['receiptText'] ?? [];
            LinklyEftService::recordReceipt($sessionId, is_array($lines) ? $lines : []);
            Log::info('Linkly receipt notification received', ['session_id' => $sessionId, 'response_type' => $responseType]);
        }

        return response()->json(['received' => true]);
    }

    /**
     * Store a manually recorded Guest donation.
     */
    public function storeGuestDonation(Request $request)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        if (!$user || !$this->canRecordDonation($user, $activeRole, $request->input('event_id'))) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
            }
            return redirect()->back()->with('error', 'Unauthorized access.');
        }
        if ($off = $this->donationsOffResponse($request)) {
            return $off;
        }

        // Same per-event email/mobile requirement as the public donation form
        // (storePublic()) — an event admin can require either independently for every guest
        // donation recorded here, whether from the full console's Quick Entry or the POS page.
        $lockedEvent = $request->filled('event_id') ? Event::find($request->input('event_id')) : null;
        $requireEmail = $lockedEvent && $lockedEvent->require_donor_email;
        $requireMobile = $lockedEvent && $lockedEvent->require_donor_mobile;

        $validated = $request->validate([
            'donor_name' => 'required|string|max:255',
            'event_id' => 'nullable|exists:events,event_id',
            'email' => ($requireEmail ? 'required' : 'nullable') . '|email|max:255',
            'mobile' => ($requireMobile ? 'required' : 'nullable') . '|string|max:20',
            'amount' => 'required|numeric|min:1',
            // Partial Pledge Payments at creation: the total being pledged, when it's more
            // than what's actually being paid right now (e.g. pledging $1000, paying $200
            // today) — only meaningful alongside a real payment (Cash/Bank/EFT), never for
            // Pending/Pledge, which have no "amount paid now" to distinguish from their own
            // total. Defaults to, and is floored at, 'amount' itself in insertGuestDonationRecord().
            'pledge_amount' => 'nullable|numeric|min:1',
            'purpose' => 'required|string|max:100',
            'purpose_details' => 'nullable|string|max:2000',
            // 'EFT Manual' — portal-only, for recording a terminal-card payment that was
            // taken on the physical device but never driven through this app's own real-time
            // EFT Terminal charge flow, so there's no gateway ledger row to link it to.
            // Not required when payment_status is Pledge — a pledge is just a donor's
            // commitment to pay later, with no method chosen yet.
            'payment_method' => ['required_unless:payment_status,Pledge', 'nullable', 'string', \App\Services\PaymentMethods::rule(['Cash', 'Bank', 'EFT Terminal', 'EFT Manual'])],
            'transaction_id' => 'nullable|string|max:100',
            // Bank/cheque details are a convenience field, not a requirement — an admin
            // recording a donation from a bank statement or receipt may not have every
            // field to hand, so none of these are mandatory even when payment_method=Bank.
            'bank_name' => 'nullable|string|max:100',
            'bank_account_no' => 'nullable|string|max:50',
            'bank_ifsc' => 'nullable|string|max:20',
            'bank_branch' => 'nullable|string|max:100',
            'donation_date' => 'required|date',
            'selections_json' => 'nullable|string',
            'payment_status' => 'nullable|string|in:Paid,Pending,Pledge',
            // Set only when payment_method is EFT Terminal — links this donation back to its
            // Linkly accreditation ledger row (see linkLedgerToDonation()).
            'linkly_session_id' => 'nullable|string|max:64',
            // Donor asked not to be identified publicly — the counter still records real
            // contact details underneath when the donor agreed to that (see the POS page's
            // own "Donor wishes to remain anonymous" flow); this flag only ever hides the
            // identity on anything donor-facing, never from the temple's own records.
            'is_anonymous' => 'nullable|boolean',
        ]);

        // Idempotency against createDonationIfApprovedPurchaseUnrecorded(): that fallback can
        // already have saved this exact donation server-side (e.g. the browser's own poll
        // loop discovered the approval and both saved it and is now also calling this route,
        // or the operator used "Check Status" from the EFTPOS pane in the meantime) — detect
        // that via the ledger row this session is linked to and just confirm success rather
        // than inserting a second donation for the same charge.
        $linklySessionId = $validated['linkly_session_id'] ?? null;
        if ($linklySessionId) {
            $existingTxn = LinklyTransaction::where('linkly_session_id', $linklySessionId)->first();
            if ($existingTxn && $existingTxn->donation_id) {
                if ($request->wantsJson()) {
                    return response()->json(['success' => true, 'message' => 'Guest donation recorded successfully.', 'donation_id' => $existingTxn->donation_id]);
                }
                return redirect()->back()->with('success', 'Guest donation recorded successfully.');
            }
        }

        try {
            $donationId = $this->insertGuestDonationRecord([
                'donor_name' => $validated['donor_name'],
                'event_id' => $validated['event_id'] ?? null,
                'email' => $validated['email'] ?? null,
                'mobile' => $validated['mobile'] ?? null,
                'amount' => $validated['amount'],
                'pledge_amount' => $validated['pledge_amount'] ?? null,
                'purpose' => $validated['purpose'],
                'purpose_details' => $validated['purpose_details'] ?? null,
                'payment_method' => $validated['payment_method'] ?? null,
                'payment_status' => $validated['payment_status'] ?? 'Paid',
                'transaction_id' => ($validated['transaction_id'] ?? '') !== '' ? $validated['transaction_id'] : 'GUEST-' . strtoupper(uniqid()),
                'bank_name' => $validated['bank_name'] ?? null,
                'bank_account_no' => $validated['bank_account_no'] ?? null,
                'bank_ifsc' => $validated['bank_ifsc'] ?? null,
                'bank_branch' => $validated['bank_branch'] ?? null,
                'donation_date' => $validated['donation_date'],
                'is_anonymous' => $validated['is_anonymous'] ?? false,
            ]);
            $this->saveDonationSelections('guest', $donationId, $validated['selections_json'] ?? null);
            $this->linkLedgerToDonation($linklySessionId, 'guest', $donationId);

            if ($request->wantsJson()) {
                // donation_id is additive — no existing caller reads this key, but the kiosk
                // confirmation screen needs it to build a receipt number (see
                // DonationReceiptService::receiptNumber()).
                return response()->json(['success' => true, 'message' => 'Guest donation recorded successfully.', 'donation_id' => $donationId]);
            }
            return redirect()->back()->with('success', 'Guest donation recorded successfully.');
        } catch (\Exception $e) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Failed to record guest donation: ' . $e->getMessage()], 500);
            }
            return redirect()->back()->with('error', 'Failed to record guest donation: ' . $e->getMessage())->withInput();
        }
    }

    /**
     * Update a devotee-linked donation record.
     */
    public function updateDevoteeDonation(Request $request, $id)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        $donation = DB::table('donations')->where('id', $id)->first();
        if (!$donation) {
            return redirect()->back()->with('error', 'Donation not found.');
        }

        if (!$user || !$this->canManageDonationForEvent($user, $activeRole, $donation->event_id)) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        // An EFT Terminal donation IS the terminal transaction record (see SciTransaction/
        // LinklyTransaction's own donation_id link) — editing it here would desync it from
        // what the gateway actually charged, with no way to reflect that edit back on the
        // real transaction. A refund (from the All Transactions list) is the only correct way
        // to change the outcome of one of these.
        if ($donation->payment_method === 'EFT Terminal') {
            return redirect()->back()->with('error', 'EFT Terminal transactions cannot be edited — use Refund instead.');
        }

        $validated = $request->validate([
            'event_id' => 'nullable|exists:events,event_id',
            'amount' => 'required|numeric|min:1',
            'payment_mode' => ['required_unless:payment_status,Pledge', 'nullable', 'string', \App\Services\PaymentMethods::rule(['Cash', 'Bank Transfer', 'Cheque', 'EFT Terminal', 'EFT Manual', 'Stripe'])],
            'payment_status' => 'required|string|in:Paid,Pending,Partially Paid,Pledge,Cancelled,Failed,Refunded',
            'transaction_id' => 'nullable|string|max:100',
            'purpose' => 'nullable|string|max:255',
            'remarks' => 'nullable|string|max:2000',
            'donation_date' => 'required|date',
        ]);

        // Partial Pledge Payments: the amount field is read-only in the UI once this pledge
        // has a confirmed payment — reject a tampered/bypassed request too, same reasoning
        // as the Blade comment on the amount field above.
        if ($donation->donation_status !== 'Pending' && round((float) $validated['amount'], 2) !== round((float) $donation->amount, 2)) {
            return redirect()->back()->with('error', 'This pledge already has a confirmed payment — its total amount can no longer be changed. Record further payments instead.');
        }

        DB::table('donations')->where('id', $id)->update([
            'event_id' => $validated['event_id'] ?? null,
            'amount' => $validated['amount'],
            'payment_method' => $validated['payment_mode'] ?? null,
            'payment_status' => $validated['payment_status'],
            // Best-effort direct mapping — syncLedgerOnManualEdit() below overwrites this
            // with the ledger-derived value whenever there's exactly one payment to resolve
            // it onto (the common case); this is the fallback for zero or several.
            'donation_status' => $this->mapPaymentStatusToDonationStatus($validated['payment_status']),
            'transaction_id' => $validated['transaction_id'] ?? $donation->transaction_id,
            'purpose' => $validated['purpose'] ?? null,
            'remarks' => $validated['remarks'] ?? null,
            'donation_date' => $validated['donation_date'],
            'updated_at' => now(),
        ]);
        $this->syncLedgerOnManualEdit('devotee', (int) $id, $validated['payment_mode'] ?? null, $validated['payment_status'], $validated['transaction_id'] ?? null);

        return redirect()->back()->with('success', 'Devotee donation updated successfully.');
    }

    /**
     * Partial Pledge Payments: the admin's own manual Edit Donation form can still change
     * payment_mode/payment_status directly (unlike amount, which is locked once a payment
     * exists) — when the donation has exactly one ledger payment (the overwhelmingly common
     * case), that single row is updated to match and donation_status/the mirror columns are
     * recomputed from it, so the Payment History table never silently disagrees with what
     * the admin just set. Zero payments (a pure Pledge) or more than one (an already-split
     * pledge) fall back to the direct parent-only update above — ambiguous to resolve onto
     * one specific payment row, and rare enough not to block the edit over.
     */
    private function mapPaymentStatusToDonationStatus(string $paymentStatus): string
    {
        return match ($paymentStatus) {
            'Paid' => 'Completed',
            'Cancelled' => 'Cancelled',
            'Partially Paid' => 'Partially Paid',
            default => 'Pending', // Pending, Pledge, Failed
        };
    }

    private function syncLedgerOnManualEdit(string $donationType, int $donationId, ?string $method, string $rawStatus, ?string $transactionId): void
    {
        $mappedStatus = match ($rawStatus) {
            'Paid' => 'Completed',
            'Cancelled', 'Failed', 'Pending' => $rawStatus,
            default => null, // Pledge / Partially Paid — ambiguous for a single ledger row, skip
        };
        if ($mappedStatus === null) {
            return;
        }

        $payments = DonationPayment::where('donation_type', $donationType)->where('donation_id', $donationId)->get();
        if ($payments->count() !== 1) {
            return;
        }

        $payment = $payments->first();
        $payment->payment_method = $method;
        $payment->payment_status = $mappedStatus;
        if ($transactionId) {
            $payment->transaction_id = $transactionId;
        }
        $payment->save();
        DonationPaymentService::recomputeParent($donationType, $donationId);
    }

    /**
     * Delete a devotee-linked donation record.
     */
    public function deleteDevoteeDonation($id)
    {
        $user = Auth::user();
        if (!$user) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        $donation = DB::table('donations')->where('id', $id)->first();
        if (!$donation) {
            return redirect()->back()->with('error', 'Donation not found.');
        }

        // Same bar EventConsoleController's own $canDeleteDonation uses — an event-admin or
        // event-entry coordinator for THIS donation's event can delete it too, not just a
        // system Admin or a role separately granted the global donations.delete permission.
        $activeRole = session('active_role', $user->role);
        $coordinatorLevel = $activeRole === 'Event Coordinator' ? EventCoordinatorLevel::of((int) $donation->event_id, $user->id) : null;
        if (!($activeRole === 'Admin' || RolePermission::can($activeRole, 'donations', 'delete') || EventCoordinatorLevel::atLeast($coordinatorLevel, 'entry'))) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        if ($donation->payment_method === 'EFT Terminal') {
            return redirect()->back()->with('error', 'EFT Terminal transactions cannot be deleted — the terminal transaction record must stay intact.');
        }

        DB::table('donations')->where('id', $id)->delete();

        return redirect()->back()->with('success', 'Devotee donation deleted successfully.');
    }

    /**
     * Update a guest donation record.
     */
    public function updateGuestDonation(Request $request, $id)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        $donation = DB::table('donations_without_logins')->where('id', $id)->first();
        if (!$donation) {
            return redirect()->back()->with('error', 'Donation not found.');
        }

        if (!$user || !$this->canManageDonationForEvent($user, $activeRole, $donation->event_id)) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
            }
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        if ($donation->payment_method === 'EFT Terminal') {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'EFT Terminal transactions cannot be edited — use Refund instead.'], 422);
            }
            return redirect()->back()->with('error', 'EFT Terminal transactions cannot be edited — use Refund instead.');
        }

        $validated = $request->validate([
            'donor_name' => 'required|string|max:255',
            'event_id' => 'nullable|exists:events,event_id',
            'email' => 'nullable|email|max:255',
            'mobile' => 'nullable|string|max:20',
            'amount' => 'required|numeric|min:1',
            'purpose' => 'required|string|max:100',
            'purpose_details' => 'nullable|string|max:2000',
            'payment_method' => ['required_unless:payment_status,Pledge', 'nullable', 'string', \App\Services\PaymentMethods::rule(['Cash', 'Bank', 'EFT Terminal', 'EFT Manual', 'Stripe'])],
            'payment_status' => 'required|string|in:Paid,Pending,Partially Paid,Pledge,Cancelled,Failed,Refunded',
            'transaction_id' => 'nullable|string|max:100',
            'donation_date' => 'required|date',
            // Set only when this update is completing a Pending donation via the EFT
            // Terminal (see event-pos-donation.blade.php's submitGuestDonation()) — links
            // this row back to its Linkly accreditation ledger row, same as a brand new
            // EFT donation would via storeGuestDonation()'s own linkLedgerToDonation() call.
            'linkly_session_id' => 'nullable|string|max:64',
        ]);

        // Partial Pledge Payments: the amount field is read-only in the UI once this pledge
        // has a confirmed payment — reject a tampered/bypassed request too. Harmless for the
        // POS's own EFT-completion call to this same route, since that always resubmits the
        // donation's existing (still-Pending) amount unchanged.
        if ($donation->donation_status !== 'Pending' && round((float) $validated['amount'], 2) !== round((float) $donation->amount, 2)) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'This pledge already has a confirmed payment — its total amount can no longer be changed.'], 422);
            }
            return redirect()->back()->with('error', 'This pledge already has a confirmed payment — its total amount can no longer be changed. Record further payments instead.');
        }

        // Idempotency against createDonationIfApprovedPurchaseUnrecorded(): that fallback
        // can already have updated this row server-side (the poll loop discovered the
        // approval first) — detect that via the ledger row this session is linked to and
        // just confirm success rather than updating a second time.
        $linklySessionId = $validated['linkly_session_id'] ?? null;
        if ($linklySessionId) {
            $existingTxn = LinklyTransaction::where('linkly_session_id', $linklySessionId)->first();
            if ($existingTxn && $existingTxn->donation_id) {
                if ($request->wantsJson()) {
                    return response()->json(['success' => true, 'message' => 'Guest donation updated successfully.']);
                }
                return redirect()->back()->with('success', 'Guest donation updated successfully.');
            }
        }

        $this->updateGuestDonationRecord((int) $id, [
            'donor_name' => $validated['donor_name'],
            'event_id' => $validated['event_id'] ?? null,
            'email' => $validated['email'] ?? null,
            'mobile' => $validated['mobile'] ?? null,
            'amount' => $validated['amount'],
            'purpose' => $validated['purpose'],
            'purpose_details' => $validated['purpose_details'] ?? null,
            'payment_method' => $validated['payment_method'] ?? null,
            'payment_status' => $validated['payment_status'],
            'transaction_id' => $validated['transaction_id'] ?? $donation->transaction_id,
            'donation_date' => $validated['donation_date'],
        ]);
        $this->syncLedgerOnManualEdit('guest', (int) $id, $validated['payment_method'] ?? null, $validated['payment_status'], $validated['transaction_id'] ?? null);
        $this->linkLedgerToDonation($linklySessionId, 'guest', (int) $id);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Guest donation updated successfully.']);
        }
        return redirect()->back()->with('success', 'Guest donation updated successfully.');
    }

    /**
     * Correct the donor's name, email and mobile on a guest donation — allowed whatever the
     * donation's state (Paid, part-paid, EFT Terminal), because these details don't touch
     * the money: amount, method and status stay locked exactly as updateGuestDonation()
     * enforces. Used by the portal transaction view's "Edit donor" form.
     */
    public function updateGuestDonor(Request $request, $id)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        $donation = DB::table('donations_without_logins')->where('id', $id)->first();
        if (!$donation || !$user || !$this->canManageDonationForEvent($user, $activeRole, $donation->event_id)) {
            $msg = $donation ? 'Unauthorized access.' : 'Donation not found.';
            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $msg], $donation ? 403 : 404)
                : redirect()->back()->with('error', $msg);
        }

        $validated = $request->validate([
            'donor_name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile' => 'nullable|string|max:20',
        ]);

        $fields = [
            'donor_name' => trim($validated['donor_name']),
            'email' => ($validated['email'] ?? null) ?: null,
            'mobile' => ($validated['mobile'] ?? null) ?: null,
        ];
        DB::table('donations_without_logins')->where('id', $id)->update($fields + ['updated_at' => now()]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Donor details updated.'] + $fields);
        }
        return redirect()->back()->with('success', 'Donor details updated.');
    }

    /**
     * Raw field update for one guest donation row — now only called from
     * updateGuestDonation() (the admin's manual edit form); the POS/EFT completion paths
     * moved to DonationPaymentService::recordPayment() under Partial Pledge Payments, since
     * completing a pledge records a new payment event rather than overwriting the row.
     * Public to match insertGuestDonationRecord()'s own visibility.
     */
    public function updateGuestDonationRecord(int $id, array $fields): void
    {
        if (isset($fields['payment_status']) && !array_key_exists('donation_status', $fields)) {
            // See syncLedgerOnManualEdit()'s own docblock — this is the direct best-effort
            // mapping, overwritten with the more accurate ledger-derived value right after
            // whenever there's exactly one payment to resolve it onto.
            $fields['donation_status'] = $this->mapPaymentStatusToDonationStatus($fields['payment_status']);
        }
        DB::table('donations_without_logins')->where('id', $id)->update(array_merge($fields, ['updated_at' => now()]));
    }

    /**
     * Delete a guest donation record.
     */
    public function deleteGuestDonation($id)
    {
        $user = Auth::user();
        if (!$user) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        $donation = DB::table('donations_without_logins')->where('id', $id)->first();
        if (!$donation) {
            return redirect()->back()->with('error', 'Donation not found.');
        }

        // Same bar EventConsoleController's own $canDeleteDonation uses — an event-admin or
        // event-entry coordinator for THIS donation's event can delete it too, not just a
        // system Admin or a role separately granted the global donations.delete permission.
        $activeRole = session('active_role', $user->role);
        $coordinatorLevel = $activeRole === 'Event Coordinator' ? EventCoordinatorLevel::of((int) $donation->event_id, $user->id) : null;
        if (!($activeRole === 'Admin' || RolePermission::can($activeRole, 'donations', 'delete') || EventCoordinatorLevel::atLeast($coordinatorLevel, 'entry'))) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        if ($donation->payment_method === 'EFT Terminal') {
            return redirect()->back()->with('error', 'EFT Terminal transactions cannot be deleted — the terminal transaction record must stay intact.');
        }

        DB::table('donations_without_logins')->where('id', $id)->delete();

        return redirect()->back()->with('success', 'Guest donation deleted successfully.');
    }

    /**
     * Manually resend the donation receipt email for an existing donation record
     * (devotee-linked or guest) — e.g. if the original send failed or the donor
     * asks for another copy.
     */
    public function resendReceipt(Request $request, $type, $id)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        if ($type === 'devotee') {
            $donation = DB::table('donations')
                ->join('devotees', 'donations.devotee_id', '=', 'devotees.devotee_id')
                ->join('users', 'devotees.user_id', '=', 'users.id')
                ->where('donations.id', $id)
                ->select('donations.*', 'users.name as donor_name', 'users.email', 'users.mobile')
                ->first();
        } elseif ($type === 'guest') {
            $donation = DB::table('donations_without_logins')->where('id', $id)->first();
        } else {
            return redirect()->back()->with('error', 'Invalid donation type.');
        }

        if (!$donation) {
            return redirect()->back()->with('error', 'Donation not found.');
        }

        if (!$user || !$this->canManageDonationForEvent($user, $activeRole, $donation->event_id)) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        if (!$donation->email) {
            $label = $type === 'devotee' ? 'This devotee' : 'This donor';
            return redirect()->back()->with('error', "{$label} has no email address on file — cannot resend a receipt.");
        }

        $purpose = $type === 'devotee' ? ($donation->remarks ?? 'General Temple Fund') : ($donation->purpose_details ?? $donation->purpose);

        // Resending a receipt should only ever reach the donor themselves, never CC the
        // event/coordinator list again — that already happened on the original send.
        DonationReceiptService::send([
            'donor_name' => $donation->donor_name,
            'donor_email' => $donation->email,
            'donor_mobile' => $donation->mobile,
            'amount' => $donation->amount,
            'payment_method' => $donation->payment_method,
            'purpose' => $purpose,
            'event_id' => $donation->event_id,
            'donation_date' => $donation->donation_date,
            'transaction_id' => $donation->transaction_id,
            'receipt_number' => DonationReceiptService::receiptNumber($type === 'devotee' ? 'D' : 'G', $donation->id),
        ], false);

        AuditLogService::log("Resent {$type} donation receipt to {$donation->donor_name}", null, $donation->event_id);

        return redirect()->back()->with('success', 'Receipt email resent successfully.');
    }

    /**
     * Manually re-check a Stripe donation's real status against Stripe — for a donation
     * stuck as 'Pending' (donor abandoned the checkout tab without completing or clicking
     * back) or 'Cancelled', this asks Stripe directly rather than waiting on a webhook that
     * will never come. See StripeReconciliationService for how the result is resolved.
     */
    public function checkStripeStatus($type, $id)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        $table = $type === 'devotee' ? 'donations' : 'donations_without_logins';
        $row = DB::table($table)->where('id', $id)->first();

        if (!$row) {
            return redirect()->back()->with('error', 'Donation not found.');
        }

        if (!$user || !$this->canManageDonationForEvent($user, $activeRole, $row->event_id)) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        if ($row->payment_method !== 'Stripe' || !in_array($row->payment_status, ['Pending', 'Cancelled'])) {
            return redirect()->back()->with('error', 'This action only applies to Stripe donations that are Pending or Cancelled.');
        }

        $result = \App\Services\StripeReconciliationService::reconcile($table, $row);

        return redirect()->back()->with($result['outcome'] === 'error' ? 'error' : 'success', $result['message']);
    }

    /**
     * Approve/verify a self-service guest donation that was submitted as Bank Transfer or
     * Cash at Temple — these sit as 'Pending' until an admin confirms the money was actually
     * received, unlike Online Payment (Stripe) which is auto-verified via the payment gateway.
     * Approving flips it to 'Paid' (so it counts in the totals) and sends the donation
     * receipt for the first time, since it wasn't sent while still unconfirmed.
     */
    public function approveGuestDonation($id)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        $donation = DB::table('donations_without_logins')->where('id', $id)->first();
        if (!$donation) {
            return redirect()->back()->with('error', 'Donation not found.');
        }

        if (!$user || !$this->canManageDonationForEvent($user, $activeRole, $donation->event_id)) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        if ($donation->payment_status !== 'Pending') {
            return redirect()->back()->with('error', 'Only pending donations can be approved.');
        }

        // Partial Pledge Payments: this button only ever shows when the mirrored
        // payment_status is 'Pending' — which, per DonationPaymentService::recomputeParent(),
        // means either one single Pending payment (the common case) or, rarely, more than
        // one Pending payment with nothing yet confirmed. This action confirms ONE payment,
        // so it needs exactly one to act on unambiguously — use the Payment History table's
        // own per-payment Confirm action for the rarer multi-pending case.
        $pendingPayments = DonationPayment::where('donation_type', 'guest')->where('donation_id', $id)->where('payment_status', 'Pending')->get();
        if ($pendingPayments->count() !== 1) {
            return redirect()->back()->with('error', 'More than one payment is pending on this donation — confirm the specific payment from its Payment History instead.');
        }
        $payment = $pendingPayments->first();
        try {
            DonationPaymentService::confirmPayment($payment);
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        DonationReceiptService::send([
            'donor_name' => $donation->donor_name,
            'donor_email' => $donation->email,
            'donor_mobile' => $donation->mobile,
            'amount' => $payment->amount,
            'payment_method' => $payment->payment_method,
            'purpose' => $donation->purpose_details ?? $donation->purpose,
            'event_id' => $donation->event_id,
            'donation_date' => $donation->donation_date,
            'transaction_id' => $payment->transaction_id,
            'receipt_number' => DonationReceiptService::receiptNumber('G', $donation->id),
        ]);

        AuditLogService::log(
            "Approved guest donation payment of {$payment->amount} from {$donation->donor_name}",
            null,
            $donation->event_id
        );

        return redirect()->back()->with('success', 'Donation approved and marked as received.');
    }

    /**
     * Approve/verify a devotee's own Bank Transfer or Cash at Temple donation — the same
     * confirm-before-it-counts rule as approveGuestDonation(), just for the devotee-linked
     * 'donations' table instead of the guest table.
     */
    public function approveDevoteeDonation($id)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        $donation = DB::table('donations')
            ->join('devotees', 'donations.devotee_id', '=', 'devotees.devotee_id')
            ->join('users', 'devotees.user_id', '=', 'users.id')
            ->where('donations.id', $id)
            ->select('donations.*', 'users.name as donor_name', 'users.email', 'users.mobile')
            ->first();

        if (!$donation) {
            return redirect()->back()->with('error', 'Donation not found.');
        }

        if (!$user || !$this->canManageDonationForEvent($user, $activeRole, $donation->event_id)) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        if ($donation->payment_status !== 'Pending') {
            return redirect()->back()->with('error', 'Only pending donations can be approved.');
        }

        // Partial Pledge Payments — see approveGuestDonation()'s identical note.
        $pendingPayments = DonationPayment::where('donation_type', 'devotee')->where('donation_id', $id)->where('payment_status', 'Pending')->get();
        if ($pendingPayments->count() !== 1) {
            return redirect()->back()->with('error', 'More than one payment is pending on this donation — confirm the specific payment from its Payment History instead.');
        }
        $payment = $pendingPayments->first();
        try {
            DonationPaymentService::confirmPayment($payment);
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        DonationReceiptService::send([
            'donor_name' => $donation->donor_name,
            'donor_email' => $donation->email,
            'donor_mobile' => $donation->mobile,
            'amount' => $payment->amount,
            'payment_method' => $payment->payment_method,
            'purpose' => $donation->remarks ?: $donation->purpose,
            'event_id' => $donation->event_id,
            'donation_date' => $donation->donation_date,
            'transaction_id' => $payment->transaction_id,
            'receipt_number' => DonationReceiptService::receiptNumber('D', $donation->id),
        ]);

        AuditLogService::log(
            "Approved devotee donation payment of {$payment->amount} from {$donation->donor_name}",
            null,
            $donation->event_id
        );

        return redirect()->back()->with('success', 'Donation approved and marked as received.');
    }

    /**
     * Record one installment against a guest pledge/donation — Partial Pledge Payments,
     * Phase B. 'EFT Terminal' is deliberately not offered here: a real terminal charge only
     * ever comes from the POS's own live pairing/polling flow, never a manually-typed
     * method on this form (same reasoning as EFT Manual's own docblock elsewhere in this
     * file) — an operator who physically took a card payment outside that flow should pick
     * EFT Manual instead.
     */
    public function addGuestPayment(Request $request, $id)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        $donation = DB::table('donations_without_logins')->where('id', $id)->first();
        if (!$donation) {
            return redirect()->back()->with('error', 'Donation not found.');
        }

        if (!$user || !$this->canManageDonationForEvent($user, $activeRole, $donation->event_id)) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => ['required', 'string', \App\Services\PaymentMethods::rule(['Cash', 'Bank', 'EFT Manual', 'Stripe'])],
            'payment_status' => 'required|string|in:Pending,Completed',
            'transaction_id' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:2000',
        ]);

        try {
            $payment = DonationPaymentService::recordPayment('guest', (int) $id, [
                'amount' => $validated['amount'],
                'payment_method' => $validated['payment_method'],
                'payment_status' => $validated['payment_status'],
                'transaction_id' => $validated['transaction_id'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $user->id,
            ]);
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        DonationReceiptService::sendForInstallment('guest', $payment);

        AuditLogService::log(
            "Recorded a payment of {$validated['amount']} ({$validated['payment_method']}) against guest donation #{$id} ({$donation->donor_name})",
            null,
            $donation->event_id
        );

        return redirect()->back()->with('success', 'Payment recorded.');
    }

    /**
     * Record one installment against a devotee pledge/donation — see addGuestPayment()'s
     * own docblock for why EFT Terminal is excluded here.
     */
    public function addDevoteePayment(Request $request, $id)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        $donation = DB::table('donations')->where('id', $id)->first();
        if (!$donation) {
            return redirect()->back()->with('error', 'Donation not found.');
        }

        if (!$user || !$this->canManageDonationForEvent($user, $activeRole, $donation->event_id)) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => ['required', 'string', \App\Services\PaymentMethods::rule(['Cash', 'Bank Transfer', 'Cheque', 'EFT Manual', 'Stripe'])],
            'payment_status' => 'required|string|in:Pending,Completed',
            'transaction_id' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:2000',
        ]);

        try {
            $payment = DonationPaymentService::recordPayment('devotee', (int) $id, [
                'amount' => $validated['amount'],
                'payment_method' => $validated['payment_method'],
                'payment_status' => $validated['payment_status'],
                'transaction_id' => $validated['transaction_id'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $user->id,
            ]);
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        DonationReceiptService::sendForInstallment('devotee', $payment);

        AuditLogService::log(
            "Recorded a payment of {$validated['amount']} ({$validated['payment_method']}) against devotee donation #{$id}",
            null,
            $donation->event_id
        );

        return redirect()->back()->with('success', 'Payment recorded.');
    }

    /**
     * Completes an existing Pending/Pledge/Partially Paid guest donation from the POS —
     * Partial Pledge Payments' own browser-driven completion path, reached via
     * event-pos-donation.blade.php's submitGuestDonation() whenever currentEditDonationId
     * is set (Cash/Bank Transfer directly, EFT Terminal via Linkly's own poll-success
     * callback). Deliberately distinct from updateGuestDonation() — that one is the admin's
     * manual field-correction form (donor name, dates, etc); this always records a NEW
     * payment event via DonationPaymentService::recordPayment() rather than overwriting the
     * donation row outright, so a partial payment never silently loses the rest of the
     * pledge. allowOverage only for EFT Terminal — see CbaSciController::
     * createRecordIfApprovedAndUnrecorded()'s identical note on why.
     */
    public function completeGuestPendingPayment(Request $request, $id)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        $donation = DB::table('donations_without_logins')->where('id', $id)->first();
        if (!$donation) {
            return response()->json(['success' => false, 'message' => 'Donation not found.'], 404);
        }

        if (!$user || !$this->canManageDonationForEvent($user, $activeRole, $donation->event_id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        // Counter staff (pos level): public-page pledges always; counter/portal ones only
        // from the event's last N days.
        if ($activeRole === 'Event Coordinator' && $donation->event_id
            && \App\Services\EventCoordinatorLevel::of((int) $donation->event_id, $user->id) === 'pos') {
            $event = \App\Models\Event::find($donation->event_id);
            if ($event && !$event->posStaffCanSee($donation)) {
                return response()->json(['success' => false, 'message' => 'This pledge is older than ' . $event->posHistoryDays() . ' days. Please ask a coordinator to take this payment.'], 403);
            }
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => ['required', 'string', \App\Services\PaymentMethods::rule(['Cash', 'Bank', 'EFT Terminal', 'EFT Manual', 'Stripe'])],
            'payment_status' => 'required|string|in:Pending,Completed',
            'transaction_id' => 'nullable|string|max:100',
            // Set only for an EFT Terminal payment via Linkly — links this payment back to
            // its Linkly accreditation ledger row (see linkLedgerToDonation()).
            'linkly_session_id' => 'nullable|string|max:64',
            // Donor details as shown on the POS while taking this payment; any correction
            // the operator made there is saved on the donation.
            'donor_name' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile' => 'nullable|string|max:20',
        ]);

        // Idempotency against createDonationIfApprovedPurchaseUnrecorded(): that fallback
        // can already have recorded this exact payment server-side (the poll loop
        // discovered the approval first) — detect that via the ledger row this session is
        // linked to and just confirm success rather than recording it a second time.
        $linklySessionId = $validated['linkly_session_id'] ?? null;
        if ($linklySessionId) {
            $existingTxn = LinklyTransaction::where('linkly_session_id', $linklySessionId)->first();
            if ($existingTxn && $existingTxn->donation_id) {
                $this->applyPosDonorDetails($donation, $request, $validated);
                return response()->json(['success' => true, 'message' => 'Payment recorded.']);
            }
        }

        try {
            $payment = DonationPaymentService::recordPayment('guest', (int) $id, [
                'amount' => $validated['amount'],
                'payment_method' => $validated['payment_method'],
                'payment_status' => $validated['payment_status'],
                'transaction_id' => $validated['transaction_id'] ?? null,
                'created_by' => $user->id,
            ], $validated['payment_method'] === 'EFT Terminal');
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $this->linkLedgerToDonation($linklySessionId, 'guest', (int) $id);
        // Saved before the receipt goes out, so the receipt carries the corrected name.
        $donation = $this->applyPosDonorDetails($donation, $request, $validated);
        // wasRecentlyCreated — see createDonationIfApprovedPurchaseUnrecorded()'s identical
        // note; Cash/Bank completions reach here too, but those never retry with the
        // same transaction_id, so this only ever matters for the EFT/Linkly case.
        if ($payment->wasRecentlyCreated) {
            DonationReceiptService::sendForInstallment('guest', $payment);
        }

        AuditLogService::log(
            "Recorded a payment of {$validated['amount']} ({$validated['payment_method']}) against guest donation #{$id} from the POS ({$donation->donor_name})",
            null,
            $donation->event_id
        );

        return response()->json(['success' => true, 'message' => 'Payment recorded.']);
    }

    /**
     * Saves donor name/email/mobile corrections made on the POS while taking a payment
     * against an existing donation. Only the fields actually sent are considered, a blank
     * name never replaces a real one, and each change is written to the audit log.
     * Returns the (re-read) donation row.
     */
    private function applyPosDonorDetails(object $donation, Request $request, array $validated): object
    {
        $changes = [];
        foreach (['donor_name', 'email', 'mobile'] as $field) {
            if (!$request->has($field)) {
                continue;
            }
            $new = trim((string) ($validated[$field] ?? ''));
            if ($field === 'donor_name' && $new === '') {
                continue;
            }
            $new = $new === '' ? null : $new;
            if ($new !== ($donation->{$field} ?? null)) {
                $changes[$field] = $new;
            }
        }
        if (!$changes) {
            return $donation;
        }

        DB::table('donations_without_logins')->where('id', $donation->id)->update($changes + ['updated_at' => now()]);

        $labels = ['donor_name' => 'name', 'email' => 'email', 'mobile' => 'mobile'];
        $parts = [];
        foreach ($changes as $field => $value) {
            $parts[] = "{$labels[$field]} '" . ($donation->{$field} ?? '') . "' → '" . ($value ?? '') . "'";
        }
        AuditLogService::log(
            "Updated donor details on guest donation #{$donation->id} from the POS: " . implode(', ', $parts),
            null,
            $donation->event_id
        );

        return DB::table('donations_without_logins')->where('id', $donation->id)->first();
    }

    /**
     * Confirms one specific pending payment (e.g. a Bank Transfer awaiting verification) —
     * the Payment History table's own per-row action, for the case approveGuestDonation()/
     * approveDevoteeDonation() can't handle unambiguously (more than one payment pending on
     * the same donation). Works for either donation_type, since the payment row itself
     * carries which table/id it belongs to.
     */
    public function confirmPayment($paymentId)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        $payment = DonationPayment::find($paymentId);
        if (!$payment) {
            return redirect()->back()->with('error', 'Payment not found.');
        }

        $table = $payment->donation_type === 'devotee' ? 'donations' : 'donations_without_logins';
        $donation = DB::table($table)->where('id', $payment->donation_id)->first();
        if (!$donation) {
            return redirect()->back()->with('error', 'Donation not found.');
        }

        if (!$user || !$this->canManageDonationForEvent($user, $activeRole, $donation->event_id)) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        if ($payment->payment_status !== 'Pending') {
            return redirect()->back()->with('error', 'Only a pending payment can be confirmed.');
        }

        try {
            DonationPaymentService::confirmPayment($payment);
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
        DonationReceiptService::sendForInstallment($payment->donation_type, $payment);

        AuditLogService::log(
            "Confirmed a payment of {$payment->amount} ({$payment->payment_method}) against {$payment->donation_type} donation #{$payment->donation_id}",
            null,
            $donation->event_id
        );

        return redirect()->back()->with('success', 'Payment confirmed.');
    }

    /**
     * Cancels one pending payment that will never arrive (e.g. the donor said bank
     * transfer but paid cash at the counter instead). It frees that share of the pledge
     * for the payment that was actually made.
     */
    public function cancelPendingPayment($paymentId)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);

        $payment = DonationPayment::find($paymentId);
        if (!$payment) {
            return redirect()->back()->with('error', 'Payment not found.');
        }

        $table = $payment->donation_type === 'devotee' ? 'donations' : 'donations_without_logins';
        $donation = DB::table($table)->where('id', $payment->donation_id)->first();
        if (!$donation) {
            return redirect()->back()->with('error', 'Donation not found.');
        }

        if (!$user || !$this->canManageDonationForEvent($user, $activeRole, $donation->event_id)) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        if ($payment->payment_status !== 'Pending') {
            return redirect()->back()->with('error', 'Only a pending payment can be cancelled here.');
        }

        DonationPaymentService::cancelPayment($payment, 'Cancelled');

        AuditLogService::log(
            "Cancelled a pending payment of {$payment->amount} ({$payment->payment_method}) against {$payment->donation_type} donation #{$payment->donation_id}",
            null,
            $donation->event_id
        );

        return redirect()->back()->with('success', 'Pending payment cancelled.');
    }

    /**
     * The logged-in devotee's own donation page — same Bank/Cash/Online tabs used on the
     * homepage and event pages, so the experience matches everywhere donations are made.
     */
    public function showDevoteeDonatePage(Request $request)
    {
        $user = Auth::user();
        $devotee = DB::table('devotees')->where('user_id', $user->id)->first();
        if (!$devotee) {
            return redirect()->route('devotee.dashboard')->with('error', 'Devotee profile not found.');
        }

        $temple = Setting::templeBranding();
        $stripeEnabled = (bool) Setting::get('stripe_enabled', true);
        $events = DB::table('events')->where('status', 'Upcoming')->orderBy('event_date', 'asc')->get();

        return view('devotee.donate', compact('temple', 'stripeEnabled', 'events', 'user'));
    }

    /**
     * Store a donation made by a logged-in devotee — same Bank/Cash/Online options as the
     * public donation form, but linked to the devotee's own account (devotee_id) rather than
     * recorded as a guest. Bank/Cash sit as 'Pending' until an admin approves them, same as
     * the guest flow; Online Payment goes through the same Stripe Checkout as everywhere else.
     */
    public function storeDevoteeSelfDonation(Request $request)
    {
        $user = Auth::user();
        $devotee = DB::table('devotees')->where('user_id', $user->id)->first();
        if (!$devotee) {
            return redirect()->route('devotee.dashboard')->with('error', 'Devotee profile not found.');
        }

        if ($off = $this->donationsOffResponse($request)) {
            return $off;
        }

        $validated = $request->validate([
            'event_id' => 'nullable|exists:events,event_id',
            'amount' => 'required|numeric|min:1',
            'purpose' => 'required|string|max:255',
            'purpose_details' => 'nullable|string|max:2000',
            'payment_method' => 'required|in:Bank,Cash,Stripe',
            'selections_json' => 'nullable|string',
        ]);

        if ($validated['payment_method'] === 'Stripe') {
            $validated['email'] = $user->email;
            return $this->startStripeCheckout($validated, $devotee->devotee_id);
        }

        // Same 'Pending until approved' rule as the guest donation flow — see storePublic().
        $transactionId = strtoupper($validated['payment_method']) . '-' . strtoupper(uniqid());

        $donationId = DB::table('donations')->insertGetId([
            'devotee_id' => $devotee->devotee_id,
            'event_id' => $validated['event_id'] ?? null,
            'amount' => $validated['amount'],
            'purpose' => $validated['purpose'],
            'payment_method' => $validated['payment_method'],
            'payment_status' => 'Pending',
            'source_channel' => \App\Services\TransactionChannel::resolve(),
            'remarks' => $validated['purpose_details'] ?? null,
            'transaction_id' => $transactionId,
            'donation_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->saveDonationSelections('devotee', $donationId, $validated['selections_json'] ?? null);
        // Partial Pledge Payments — see insertGuestDonationRecord()'s identical note; this
        // donor-self-reported Bank/Cash claim isn't confirmed yet, so the ledger row starts
        // Pending too, same as the donation itself.
        DonationPaymentService::recordPayment('devotee', $donationId, [
            'amount' => $validated['amount'], 'payment_method' => $validated['payment_method'],
            'payment_status' => 'Pending', 'transaction_id' => $transactionId, 'received_at' => now(),
        ]);

        DonationReceiptService::sendPendingNotice([
            'donor_name' => $user->name,
            'donor_email' => $user->email,
            'amount' => $validated['amount'],
            'payment_method' => $validated['payment_method'],
            'purpose' => $validated['purpose_details'] ?? $validated['purpose'],
            'event_id' => $validated['event_id'] ?? null,
            'donation_date' => now()->toDateString(),
            'transaction_id' => $transactionId,
            'receipt_number' => DonationReceiptService::receiptNumber('D', $donationId),
        ]);

        $currency = Setting::get('currency_code', 'AUD');
        $message = 'Thank you! Your donation of ' . $currency . ' ' . number_format($validated['amount'], 2) . ' has been recorded and is pending confirmation.';

        if ($validated['payment_method'] === 'Bank') {
            $message = 'Thank you! Please complete your bank transfer using the details shown. Your donation will be confirmed once we verify the transfer, and a receipt will be emailed to you then.';
        } elseif ($validated['payment_method'] === 'Cash') {
            $message = 'Thank you! Your donation has been recorded. Please hand your offering to the temple counter — a receipt will be emailed to you once it is confirmed.';
        }

        return redirect()->route('devotee.dashboard')->with('success', $message);
    }

    /**
     * Store a public donation (no login required) — general fund or tied to a specific event.
     * Covers all three donor-facing options: Bank Transfer, Cash at Temple, and Online Payment.
     */
    public function storePublic(Request $request)
    {
        // Some events (e.g. those needing to trace every donor for a receipt/audit trail)
        // require an email and/or mobile — each independently, via the event's own
        // require_donor_email / require_donor_mobile settings.
        $lockedEvent = $request->filled('event_id') ? Event::find($request->input('event_id')) : null;
        $requireEmail = $lockedEvent && $lockedEvent->require_donor_email;
        $requireMobile = $lockedEvent && $lockedEvent->require_donor_mobile;

        // Defense in depth: the public page already hides the form for a closed event, but a
        // direct POST (stale tab, replay) must not be allowed to record a donation either.
        if ($lockedEvent && $lockedEvent->isClosedForDonations()) {
            return redirect()->back()->with('error', 'This event is now closed and is no longer accepting donations.');
        }
        if ($off = $this->donationsOffResponse($request)) {
            return $off;
        }

        // A manual check, not a validate() rule — see AuthController::login()'s own comment:
        // a Closure validation rule is silently skipped when the field is entirely absent
        // from the request, which must still be rejected once reCAPTCHA is enabled.
        if (!\App\Services\RecaptchaService::verify($request->input('g-recaptcha-response'), $request->ip())) {
            return redirect()->back()->withErrors(['g-recaptcha-response' => 'Please complete the reCAPTCHA verification.'])->withInput();
        }

        $validated = $request->validate([
            'donor_name' => 'required|string|max:255',
            'event_id' => 'nullable|exists:events,event_id',
            'email' => ($requireEmail ? 'required' : 'nullable') . '|email|max:255',
            'mobile' => ($requireMobile ? 'required' : 'nullable') . '|string|max:20',
            'amount' => 'required|numeric|min:1',
            'purpose' => 'required|string|max:255',
            'purpose_details' => 'nullable|string|max:2000',
            // Pledge is what the public pages now submit (see donate-form's $pledgeMode).
            // Bank/Cash stay accepted so a page left open from before this release still
            // submits cleanly.
            'payment_method' => 'required|in:Pledge,Bank,Cash,Stripe',
            'transaction_id' => 'nullable|string|max:100',
            'selections_json' => 'nullable|string',
        ]);

        if ($validated['payment_method'] === 'Stripe') {
            return $this->startStripeCheckout($validated);
        }

        // Public Pledge: the whole amount is promised, nothing paid — payment_status=Pledge,
        // no payment method, no ledger row (insertGuestDonationRecord() handles all of
        // that, same path the POS/portal Pledge uses). It's later paid off by bank transfer
        // (portal → Add Payment / approve) or at the counter (POS → Pending Transactions).
        if ($validated['payment_method'] === 'Pledge') {
            $donationId = $this->insertGuestDonationRecord([
                'donor_name' => $validated['donor_name'],
                'event_id' => $validated['event_id'] ?? null,
                'email' => $validated['email'] ?? null,
                'mobile' => $validated['mobile'] ?? null,
                'amount' => $validated['amount'],
                'purpose' => $validated['purpose'],
                'purpose_details' => $validated['purpose_details'] ?? null,
                'payment_method' => null,
                'payment_status' => 'Pledge',
                'transaction_id' => 'PLEDGE-' . strtoupper(uniqid()),
                'donation_date' => now()->toDateString(),
            ]);
            $this->saveDonationSelections('guest', $donationId, $validated['selections_json'] ?? null);

            $currency = Setting::get('currency_code', 'AUD');
            return redirect()->back()->with('success_donation', 'Thank you! Your pledge of ' . $currency . ' '
                . number_format($validated['amount'], 2) . ' has been recorded. You can pay it by bank transfer using the details shown, or at the temple counter — an official receipt will be emailed to you once payment is received.');
        }

        // Bank Transfer and Cash at Temple are self-reported by the donor — nobody has
        // actually confirmed the money changed hands yet, so these sit as 'Pending' until
        // an admin approves them (see approveGuestDonation()). Online Payment (Stripe) is
        // the only method that's auto-verified, since Stripe's own API confirms the charge.
        $transactionId = $validated['transaction_id'] ?? strtoupper($validated['payment_method']) . '-' . strtoupper(uniqid());

        $donationId = DB::table('donations_without_logins')->insertGetId([
            'donor_name' => $validated['donor_name'],
            'event_id' => $validated['event_id'] ?? null,
            'email' => $validated['email'] ?? null,
            'mobile' => $validated['mobile'] ?? null,
            'amount' => $validated['amount'],
            'purpose' => $validated['purpose'],
            'purpose_details' => $validated['purpose_details'] ?? null,
            'payment_method' => $validated['payment_method'],
            'payment_status' => 'Pending',
            'source_channel' => \App\Services\TransactionChannel::resolve(),
            'transaction_id' => $transactionId,
            'bank_name' => null,
            'bank_account_no' => null,
            'bank_ifsc' => null,
            'bank_branch' => null,
            'donation_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->saveDonationSelections('guest', $donationId, $validated['selections_json'] ?? null);
        // Partial Pledge Payments — see insertGuestDonationRecord()'s identical note.
        DonationPaymentService::recordPayment('guest', $donationId, [
            'amount' => $validated['amount'], 'payment_method' => $validated['payment_method'],
            'payment_status' => 'Pending', 'transaction_id' => $transactionId, 'received_at' => now(),
        ]);

        DonationReceiptService::sendPendingNotice([
            'donor_name' => $validated['donor_name'],
            'donor_email' => $validated['email'] ?? null,
            'amount' => $validated['amount'],
            'payment_method' => $validated['payment_method'],
            'purpose' => $validated['purpose_details'] ?? $validated['purpose'],
            'event_id' => $validated['event_id'] ?? null,
            'donation_date' => now()->toDateString(),
            'transaction_id' => $transactionId,
            'receipt_number' => DonationReceiptService::receiptNumber('G', $donationId),
        ]);

        $currency = Setting::get('currency_code', 'AUD');
        $message = 'Thank you! Your donation of ' . $currency . ' ' . number_format($validated['amount'], 2) . ' has been recorded and is pending confirmation.';

        if ($validated['payment_method'] === 'Bank') {
            $message = 'Thank you! Please complete your bank transfer using the details shown. Your donation of ' . $currency . ' ' . number_format($validated['amount'], 2) . ' will be confirmed once we verify the transfer, and a receipt will be emailed to you then.';
        } elseif ($validated['payment_method'] === 'Cash') {
            $message = 'Thank you! Your donation of ' . $currency . ' ' . number_format($validated['amount'], 2) . ' has been recorded. Please hand your offering to the temple counter — a receipt will be emailed to you once it is confirmed.';
        }

        // The official receipt is not sent here — Bank/Cash donations are still unverified
        // at this point. It goes out from approveGuestDonation() once an admin confirms it;
        // sendPendingNotice() above only sent the "here's what to do next" reminder.

        return redirect()->back()->with('success_donation', $message);
    }

    /**
     * Create a Stripe Checkout Session for an online donation and redirect the donor to it.
     * A 'Pending' row is inserted first (keyed by the Checkout Session id) so the success
     * callback and the webhook both have something to flip to 'Paid' — neither one inserts.
     *
     * Pass $devoteeId when this is a logged-in devotee's own donation — the pending row goes
     * into the devotee-linked 'donations' table instead of the guest 'donations_without_logins'
     * table, so it's correctly attributed to their account from the start.
     */
    private function startStripeCheckout(array $validated, ?int $devoteeId = null)
    {
        if (!Setting::get('stripe_enabled', true) || !StripeConfigService::secret()) {
            return redirect()->back()->with('error', 'Online payment is currently unavailable. Please choose Bank Transfer or Cash at Temple instead.')->withInput();
        }

        $table = $devoteeId ? 'donations' : 'donations_without_logins';

        if ($devoteeId) {
            $donationId = DB::table('donations')->insertGetId([
                'devotee_id' => $devoteeId,
                'event_id' => $validated['event_id'] ?? null,
                'amount' => $validated['amount'],
                'purpose' => $validated['purpose'],
                'payment_method' => 'Stripe',
                'payment_status' => 'Pending',
                'source_channel' => \App\Services\TransactionChannel::resolve(),
                'remarks' => $validated['purpose_details'] ?? null,
                'transaction_id' => null,
                'donation_date' => now()->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->saveDonationSelections('devotee', $donationId, $validated['selections_json'] ?? null);
            $pendingPayment = DonationPaymentService::recordPayment('devotee', $donationId, [
                'amount' => $validated['amount'], 'payment_method' => 'Stripe', 'payment_status' => 'Pending', 'received_at' => now(),
            ]);
        } else {
            $donationId = DB::table('donations_without_logins')->insertGetId([
                'donor_name' => $validated['donor_name'],
                'event_id' => $validated['event_id'] ?? null,
                'email' => $validated['email'] ?? null,
                'mobile' => $validated['mobile'] ?? null,
                'amount' => $validated['amount'],
                'purpose' => $validated['purpose'],
                'purpose_details' => $validated['purpose_details'] ?? null,
                'payment_method' => 'Stripe',
                'payment_status' => 'Pending',
                'source_channel' => \App\Services\TransactionChannel::resolve(),
                'transaction_id' => null,
                'bank_name' => null,
                'bank_account_no' => null,
                'bank_ifsc' => null,
                'bank_branch' => null,
                'donation_date' => now()->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->saveDonationSelections('guest', $donationId, $validated['selections_json'] ?? null);
            $pendingPayment = DonationPaymentService::recordPayment('guest', $donationId, [
                'amount' => $validated['amount'], 'payment_method' => 'Stripe', 'payment_status' => 'Pending', 'received_at' => now(),
            ]);
        }

        $currency = strtolower(Setting::get('currency_code', 'AUD'));
        $templeName = Setting::get('temple_name', 'Temple Donation');
        $heroImageUrl = url(Setting::get('temple_hero_image', '/images/temple_landing.jpg'));

        $eventName = null;
        if (!empty($validated['event_id'])) {
            $eventName = Event::find($validated['event_id'])?->event_name;
        }

        $descriptionParts = array_filter([$eventName, $validated['purpose_details'] ?? null]);
        $description = $descriptionParts
            ? implode(' — ', $descriptionParts)
            : 'Thank you for supporting ' . $templeName . '.';

        try {
            $stripe = new StripeClient(StripeConfigService::secret());
            $session = $stripe->checkout->sessions->create([
                'mode' => 'payment',
                'payment_method_types' => ['card'],
                'customer_email' => $validated['email'] ?? null,
                'submit_type' => 'donate',
                'line_items' => [[
                    'price_data' => [
                        'currency' => $currency,
                        'unit_amount' => (int) round($validated['amount'] * 100),
                        'product_data' => [
                            'name' => $validated['purpose'] . ' — ' . $templeName,
                            'description' => $description,
                            'images' => [$heroImageUrl],
                        ],
                    ],
                    'quantity' => 1,
                ]],
                'custom_text' => [
                    'submit' => [
                        'message' => 'Your generosity supports ' . $templeName . ' and the community it serves. A receipt will be emailed to you once confirmed.',
                    ],
                ],
                'success_url' => route('donate.stripe.success') . '?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => route('donate.stripe.cancel', ['donation' => $donationId, 'table' => $table]),
                'metadata' => ['donation_id' => (string) $donationId, 'table' => $table],
            ]);
        } catch (\Exception $e) {
            $pendingPayment->payment_status = 'Failed';
            $pendingPayment->save();
            DonationPaymentService::recomputeParent($pendingPayment->donation_type, $donationId);
            Log::error('Stripe checkout session creation failed: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Unable to start the online payment right now. Please try Bank Transfer or Cash at Temple instead.')->withInput();
        }

        DB::table($table)->where('id', $donationId)->update([
            'transaction_id' => $session->id,
            'updated_at' => now(),
        ]);
        $pendingPayment->transaction_id = $session->id;
        $pendingPayment->save();

        return redirect($session->url);
    }

    /**
     * Find a Stripe-initiated donation by its Checkout Session id across both donation
     * tables (guest and devotee-linked) — returns [tableName, row] or [null, null].
     */
    private function findStripeDonationByTransactionId(string $sessionId): array
    {
        $donation = DB::table('donations_without_logins')->where('transaction_id', $sessionId)->first();
        if ($donation) {
            return ['donations_without_logins', $donation];
        }

        $donation = DB::table('donations')->where('transaction_id', $sessionId)->first();
        if ($donation) {
            return ['donations', $donation];
        }

        return [null, null];
    }

    /**
     * Partial Pledge Payments: Stripe's own success/webhook/cancel handlers flip the
     * donation row's payment_status directly (kept as-is below, for the receipt-dedup
     * guard they already rely on) — this keeps the matching ledger payment row and the
     * donation_status/mirror columns in sync with it, the same way approveGuestDonation()/
     * confirmPayment() do for Bank/Cash. A fresh Stripe Checkout always creates exactly one
     * Pending ledger row (see startStripeCheckout()), so there's exactly one to resolve.
     */
    private function resolveSinglePendingPayment(string $table, int $donationId, string $status): void
    {
        $donationType = $table === 'donations' ? 'devotee' : 'guest';
        $payment = DonationPayment::where('donation_type', $donationType)->where('donation_id', $donationId)->where('payment_status', 'Pending')->first();
        if (!$payment) {
            return;
        }
        $payment->payment_status = $status;
        $payment->save();
        DonationPaymentService::recomputeParent($donationType, $donationId);
    }

    /**
     * Stripe redirects the donor here after a successful Checkout Session.
     */
    public function stripeSuccess(Request $request)
    {
        $sessionId = $request->query('session_id');
        if (!$sessionId) {
            return redirect()->route('home')->with('error', 'Missing payment session.');
        }

        [$table, $donation] = $this->findStripeDonationByTransactionId($sessionId);
        if (!$donation) {
            return redirect()->route('home')->with('error', 'We could not find that donation.');
        }

        // Devotee-linked donations land back on their own dashboard; guest donations
        // land back on the homepage, matching where each donation started.
        $redirectRoute = $table === 'donations' ? 'devotee.dashboard' : 'home';
        $flashKey = $table === 'donations' ? 'success' : 'success_donation';

        // The webhook may have already confirmed it — treat that as equally valid.
        if ($donation->payment_status !== 'Paid') {
            try {
                $stripe = new StripeClient(StripeConfigService::secret());
                $session = $stripe->checkout->sessions->retrieve($sessionId);
            } catch (\Exception $e) {
                Log::error('Stripe session verification failed: ' . $e->getMessage());
                return redirect()->route($redirectRoute)->with('error', 'Could not verify your payment. Please contact the temple office if you were charged.');
            }

            if ($session->payment_status === 'paid') {
                // Guarded by payment_status != 'Paid' so that if the webhook already flipped
                // this donation to Paid a moment earlier, this update (and therefore the
                // receipt email below) is skipped — avoids sending the receipt twice.
                $justConfirmed = DB::table($table)
                    ->where('id', $donation->id)
                    ->where('payment_status', '!=', 'Paid')
                    ->update(['payment_status' => 'Paid', 'updated_at' => now()]);

                if ($justConfirmed) {
                    $this->resolveSinglePendingPayment($table, $donation->id, 'Completed');
                    DonationReceiptService::send(DonationReceiptService::payloadForRow($table, $donation));
                }
            } else {
                return redirect()->route($redirectRoute)->with('error', 'Payment was not completed.');
            }
        }

        $currency = Setting::get('currency_code', 'AUD');
        return redirect()->route($redirectRoute)->with($flashKey, 'Thank you! Your donation of ' . $currency . ' ' . number_format($donation->amount, 2) . ' was received successfully via Stripe.');
    }

    /**
     * Stripe redirects the donor here if they abandon Checkout without paying.
     */
    public function stripeCancel(Request $request)
    {
        $donationId = $request->query('donation');
        $table = $request->query('table') === 'donations' ? 'donations' : 'donations_without_logins';

        if ($donationId) {
            $updated = DB::table($table)
                ->where('id', $donationId)
                ->where('payment_status', 'Pending')
                ->update(['payment_status' => 'Cancelled', 'updated_at' => now()]);
            if ($updated) {
                $this->resolveSinglePendingPayment($table, (int) $donationId, 'Cancelled');
            }
        }

        $redirectRoute = $table === 'donations' ? 'devotee.dashboard' : 'home';

        return redirect()->route($redirectRoute)->with('error', 'Your donation was cancelled — no payment was taken.');
    }

    /**
     * Authoritative confirmation from Stripe, independent of whether the donor's browser
     * ever made it back to the success page. Excluded from CSRF verification (see
     * bootstrap/app.php) since Stripe posts here directly, not via a browser form.
     */
    public function stripeWebhook(Request $request)
    {
        $payload = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature');
        $webhookSecret = StripeConfigService::webhookSecret();

        try {
            if ($webhookSecret) {
                $event = Webhook::constructEvent($payload, $sigHeader, $webhookSecret);
            } else {
                $event = json_decode($payload);
                Log::warning('Stripe webhook received without STRIPE_WEBHOOK_SECRET configured — signature was not verified.');
            }
        } catch (SignatureVerificationException | \UnexpectedValueException $e) {
            Log::warning('Stripe webhook signature verification failed: ' . $e->getMessage());
            return response('Invalid signature', 400);
        }

        $sessionId = $event->data->object->id ?? null;

        // Event ticket checkouts carry flow=event_ticket — handled entirely by the ticket
        // module (its own orders table) and never reach the donation lookup below.
        $ticketMetadata = $event->data->object->metadata ?? null;
        $ticketFlow = is_object($ticketMetadata) ? ($ticketMetadata->flow ?? null) : (is_array($ticketMetadata) ? ($ticketMetadata['flow'] ?? null) : null);
        if ($ticketFlow === \App\Services\EventTicketStripe::FLOW && $sessionId) {
            \App\Services\EventTicketStripe::handleWebhook((string) ($event->type ?? ''), $event->data->object);
            return response('OK', 200);
        }

        if (($event->type ?? null) === 'checkout.session.completed' && $sessionId) {
            $metadata = (array) ($event->data->object->metadata ?? []);
            if (($metadata['flow'] ?? null) === 'devotee_payment') {
                app(DevoteeController::class)->confirmDevoteeStripePayment($metadata, $sessionId);
                return response('OK', 200);
            }

            [$table, $donation] = $this->findStripeDonationByTransactionId($sessionId);

            if ($table && $donation) {
                // Guarded by payment_status != 'Paid' so that if the donor's own browser
                // already confirmed via stripeSuccess(), this update (and the receipt email)
                // is skipped.
                $justConfirmed = DB::table($table)
                    ->where('id', $donation->id)
                    ->where('payment_status', '!=', 'Paid')
                    ->update(['payment_status' => 'Paid', 'updated_at' => now()]);

                if ($justConfirmed) {
                    $this->resolveSinglePendingPayment($table, $donation->id, 'Completed');
                    DonationReceiptService::send(DonationReceiptService::payloadForRow($table, $donation));
                }
            }
        }

        return response('OK', 200);
    }
}
