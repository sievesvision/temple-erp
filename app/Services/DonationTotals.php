<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The ONE definition every donation report uses for "received" and "pending", now that a
 * donation can be a Pledge (nothing paid) or Partially Paid (some paid, some still owed):
 *
 *   received    = Paid → its full amount (exactly as every report has always counted it)
 *                 Partially Paid → its Completed donation_payments so far
 *   outstanding = Pending / Pledge → its full amount
 *                 Partially Paid → amount − Completed payments so far
 *
 * Cancelled/Failed/Refunded count towards neither. For data with no Pledge/Partially Paid
 * rows (everything recorded before Partial Pledge Payments) this reduces to exactly the old
 * "Paid sum" / "Pending sum", so historical totals don't move.
 *
 * Two shapes: row-level (EventDonationBreakdown rows, which already carry ->payments /
 * ->total_paid / ->outstanding_balance) and query-level (a filtered builder over the
 * donations / donations_without_logins table, for the SQL-aggregated reports).
 */
class DonationTotals
{
    public const OPEN_STATUSES = ['Pending', 'Pledge', 'Partially Paid'];

    // ---------- Row level ----------

    public static function received(object $row): float
    {
        return match ($row->payment_status ?? null) {
            'Paid' => (float) $row->amount,
            'Partially Paid' => (float) ($row->total_paid ?? 0),
            default => 0.0,
        };
    }

    public static function outstanding(object $row): float
    {
        return match ($row->payment_status ?? null) {
            'Pending', 'Pledge' => (float) $row->amount,
            'Partially Paid' => (float) ($row->outstanding_balance ?? 0),
            default => 0.0,
        };
    }

    public static function hasReceived(object $row): bool
    {
        return self::received($row) > 0.004;
    }

    public static function isOpen(object $row): bool
    {
        return in_array($row->payment_status ?? null, self::OPEN_STATUSES, true) && self::outstanding($row) > 0.004;
    }

    /**
     * received() split by the method each payment actually came in by. A Paid donation
     * whose Completed payments cover it uses those payments (so a pledge paid part Cash,
     * part Card splits correctly instead of reading 'Split'); a Paid row with no matching
     * ledger falls back to its own payment_method/amount, as reports always did.
     *
     * @return array<string, float> raw method => amount (callers normalise Bank naming)
     */
    public static function receivedByMethod(object $row): array
    {
        $status = $row->payment_status ?? null;
        if (!in_array($status, ['Paid', 'Partially Paid'], true)) {
            return [];
        }
        $completed = collect($row->payments ?? [])->where('payment_status', 'Completed');
        $ledgerTotal = round((float) $completed->sum('amount'), 2);

        if ($status === 'Paid' && abs($ledgerTotal - (float) $row->amount) > 0.004) {
            return [(string) ($row->payment_method ?? '') => (float) $row->amount];
        }

        $out = [];
        foreach ($completed as $p) {
            $k = (string) ($p->payment_method ?? '');
            $out[$k] = ($out[$k] ?? 0) + (float) $p->amount;
        }
        return $out;
    }

    /**
     * For rows fetched straight from donations / donations_without_logins (no
     * EventDonationBreakdown): sets ->total_paid / ->outstanding_balance on the Partially
     * Paid ones from the ledger, so the row-level helpers above work on them too.
     */
    public static function annotate(\Illuminate\Support\Collection $rows, string $donationType): \Illuminate\Support\Collection
    {
        $partialIds = $rows->where('payment_status', 'Partially Paid')->pluck('id');
        $paid = $partialIds->isEmpty() ? [] : self::completedByDonation($donationType === 'devotee' ? 'donations' : 'donations_without_logins', $partialIds);
        foreach ($rows as $row) {
            if (($row->payment_status ?? null) === 'Partially Paid') {
                $row->total_paid = round($paid[$row->id] ?? 0, 2);
                $row->outstanding_balance = max(0, round((float) $row->amount - $row->total_paid, 2));
            }
        }
        return $rows;
    }

    // ---------- Query level ----------

    /** @param Builder $query a filtered query over $table (not yet constrained by status). */
    public static function receivedSum(Builder $query, string $table, string $amountCol = 'amount'): float
    {
        $paid = (float) (clone $query)->where('payment_status', 'Paid')->sum($amountCol);
        if (!self::hasLedger($table)) {
            return $paid;
        }
        return $paid + self::ledgerCompletedFor($query, $table, 'Partially Paid');
    }

    public static function outstandingSum(Builder $query, string $table, string $amountCol = 'amount'): float
    {
        $open = (float) (clone $query)->whereIn('payment_status', ['Pending', 'Pledge'])->sum($amountCol);
        if (!self::hasLedger($table)) {
            return $open;
        }
        $partialPledged = (float) (clone $query)->where('payment_status', 'Partially Paid')->sum($amountCol);
        return $open + max(0, $partialPledged - self::ledgerCompletedFor($query, $table, 'Partially Paid'));
    }

    public static function receivedCount(Builder $query, string $table): int
    {
        return (clone $query)->whereIn('payment_status', self::hasLedger($table) ? ['Paid', 'Partially Paid'] : ['Paid'])->count();
    }

    public static function openCount(Builder $query, string $table): int
    {
        return (clone $query)->whereIn('payment_status', self::hasLedger($table) ? self::OPEN_STATUSES : ['Pending'])->count();
    }

    /**
     * Completed ledger money for the Partially Paid donations in $query, grouped by an
     * expression over the PARENT row (e.g. "COALESCE(source_channel,'unknown')" or
     * "DATE(donation_date)") — lets a grouped report add partial receipts to its buckets.
     *
     * @return array<string, float>
     */
    public static function partialReceivedGroupedBy(Builder $query, string $table, string $parentExpr): array
    {
        if (!self::hasLedger($table)) {
            return [];
        }
        $ids = (clone $query)->where('payment_status', 'Partially Paid')->pluck('id');
        if ($ids->isEmpty()) {
            return [];
        }
        $paidByDonation = self::completedByDonation($table, $ids);
        $out = [];
        foreach (DB::table($table)->whereIn('id', $ids)->selectRaw("id, {$parentExpr} as k")->get() as $r) {
            $k = (string) $r->k;
            $out[$k] = ($out[$k] ?? 0) + ($paidByDonation[$r->id] ?? 0);
        }
        return $out;
    }

    /** Completed ledger money by payment method, for the donations in $query with the given statuses. */
    public static function ledgerByMethod(Builder $query, string $table, array $statuses): array
    {
        if (!self::hasLedger($table)) {
            return [];
        }
        $ids = (clone $query)->whereIn('payment_status', $statuses)->pluck('id');
        if ($ids->isEmpty()) {
            return [];
        }
        return DB::table('donation_payments')
            ->where('donation_type', self::donationType($table))
            ->whereIn('donation_id', $ids)
            ->where('payment_status', 'Completed')
            ->selectRaw('payment_method as k, SUM(amount) as total')
            ->groupBy('k')
            ->pluck('total', 'k')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    private static function ledgerCompletedFor(Builder $query, string $table, string $status): float
    {
        $ids = (clone $query)->where('payment_status', $status)->pluck('id');
        if ($ids->isEmpty()) {
            return 0.0;
        }
        return (float) DB::table('donation_payments')
            ->where('donation_type', self::donationType($table))
            ->whereIn('donation_id', $ids)
            ->where('payment_status', 'Completed')
            ->sum('amount');
    }

    private static function completedByDonation(string $table, $ids): array
    {
        return DB::table('donation_payments')
            ->where('donation_type', self::donationType($table))
            ->whereIn('donation_id', $ids)
            ->where('payment_status', 'Completed')
            ->selectRaw('donation_id, SUM(amount) as total')
            ->groupBy('donation_id')
            ->pluck('total', 'donation_id')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    private static function hasLedger(string $table): bool
    {
        return in_array($table, ['donations', 'donations_without_logins'], true);
    }

    private static function donationType(string $table): string
    {
        return $table === 'donations' ? 'devotee' : 'guest';
    }
}
