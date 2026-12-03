<?php

namespace App\Services;

use App\Models\CashBanking;
use App\Models\CashSettlement;
use App\Models\EftTerminal;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only figures for the counter's Cash & Settlement workspace (tickets till). Nothing
 * here changes how a settlement is worked out: the cash figures (opening float, cash sales,
 * expected) come straight from CashSettlementService::preview(), and settling still posts
 * to CashSettlementController::runSettlement(). This class only gathers what the screen
 * shows around them:
 *
 *  - every ticket order in the open session, any payment method and status (the settlement
 *    itself only claims Paid cash orders — non-cash orders are never "claimed", so the
 *    session for them is simply "since the last settlement was run");
 *  - card attempts that never became an order (declined, cancelled, failed, still waiting);
 *  - card totals per terminal: what the POS recorded as EFTPOS orders against what the
 *    terminal approved. The terminals don't send their own settlement totals to the app,
 *    so that column is reported as unavailable rather than guessed.
 */
class TillWorkspace
{
    /** How far back to look for non-cash activity when no settlement has ever been run. */
    private const FIRST_SESSION_DAYS = 30;

    public static function methodGroup(?string $method): string
    {
        $m = strtolower((string) $method);
        if ($m === 'cash') {
            return 'cash';
        }
        if (in_array($m, ['eft terminal', 'eft manual', 'eftpos', 'card'], true)) {
            return 'eftpos';
        }

        return 'other';
    }

    public static function methodLabel(?string $method): string
    {
        return match (self::methodGroup($method)) {
            'cash' => 'Cash',
            'eftpos' => 'EFTPOS',
            default => $method === 'Bank Transfer' ? 'Bank transfer' : ($method ?: 'Other'),
        };
    }

    public static function build(bool $includeHistory): array
    {
        $preview = CashSettlementService::preview('tickets', null);
        $lastSettledAt = CashSettlementService::lastSettledAt('tickets', null);
        $since = $lastSettledAt ?? now()->subDays(self::FIRST_SESSION_DAYS)->startOfDay();

        $terminals = EftTerminal::query()->get(['id', 'label'])->keyBy('id');
        $ledger = self::ledger($since);
        $orders = self::orders($since);

        // Which terminal took each card order (the approved purchase that created it).
        $terminalByOrder = $ledger->where('kind', 'purchase')->where('outcome', 'approved')
            ->filter(fn ($l) => $l['order_id'])
            ->mapWithKeys(fn ($l) => [$l['order_id'] => $l['terminal_id']]);
        $refundedOrders = $ledger->where('kind', 'refund')->where('outcome', 'approved')
            ->pluck('order_id')->filter()->flip();

        $rows = collect();
        foreach ($orders as $o) {
            $group = self::methodGroup($o->payment_method);
            $status = match ($o->payment_status) {
                'Paid' => 'successful',
                'Pending' => 'pending',
                'Cancelled' => ($group === 'eftpos' || isset($refundedOrders[$o->id])) ? 'refunded' : 'voided',
                'Failed' => 'failed',
                default => 'pending',
            };
            $terminalId = $terminalByOrder[$o->id] ?? null;
            $items = collect($o->items ?? []);
            $rows->push([
                'key' => 'o' . $o->id,
                'type' => 'order',
                'id' => $o->id,
                'ref' => '#' . $o->id,
                'txn_ref' => $o->transaction_id,
                'at' => Carbon::parse($o->created_at),
                'customer' => $o->customer_name ?: 'Walk-in',
                'contact' => trim(($o->mobile ?? '') . ' ' . ($o->email ?? '')),
                'method' => $o->payment_method,
                'method_group' => $group,
                'method_label' => self::methodLabel($o->payment_method),
                'terminal_id' => $terminalId,
                'terminal' => $terminalId ? ($terminals[$terminalId]->label ?? 'Terminal') : null,
                'operator' => $o->operator_name ?? null,
                'channel' => TransactionChannel::label($o->source_channel ?? null),
                'status' => $status,
                'items' => $items->map(fn ($i) => ['name' => $i->ticket_name, 'qty' => (int) $i->quantity, 'total' => (float) $i->line_total])->values()->all(),
                'tickets' => $items->pluck('ticket_name')->unique()->values()->all(),
                'amount' => (float) $o->total_amount,
            ]);
        }

        // Card attempts that never became an order — the only place a declined or abandoned
        // card payment is visible at the counter.
        foreach ($ledger->where('kind', 'purchase')->where('outcome', '!=', 'approved') as $l) {
            $rows->push([
                'key' => 'l' . $l['provider'] . $l['id'],
                'type' => 'attempt',
                'id' => null,
                'ref' => $l['ref'],
                'txn_ref' => $l['ref'],
                'at' => $l['at'],
                'customer' => $l['customer'] ?: 'Walk-in',
                'contact' => '',
                'method' => 'EFT Terminal',
                'method_group' => 'eftpos',
                'method_label' => 'EFTPOS',
                'terminal_id' => $l['terminal_id'],
                'terminal' => $l['terminal_id'] ? ($terminals[$l['terminal_id']]->label ?? 'Terminal') : null,
                'operator' => $l['operator'],
                'channel' => TransactionChannel::label($l['channel']),
                'status' => $l['outcome'] === 'pending' ? 'pending' : 'failed',
                'status_note' => ucfirst($l['outcome']),
                'items' => [],
                'tickets' => $l['tickets'],
                'amount' => $l['amount'],
            ]);
        }

        $rows = $rows->sortByDesc(fn ($r) => $r['at']->timestamp)->values();
        $ok = $rows->where('status', 'successful');
        $refunds = $rows->where('status', 'refunded');

        $summary = [
            'net' => round($ok->sum('amount') , 2),
            'net_count' => $ok->count(),
            'cash' => round($ok->where('method_group', 'cash')->sum('amount'), 2),
            'cash_count' => $ok->where('method_group', 'cash')->count(),
            'eftpos' => round($ok->where('method_group', 'eftpos')->sum('amount'), 2),
            'eftpos_count' => $ok->where('method_group', 'eftpos')->count(),
            'other' => round($ok->where('method_group', 'other')->sum('amount'), 2),
            'other_count' => $ok->where('method_group', 'other')->count(),
            'refunds' => round($refunds->sum('amount'), 2),
            'refunds_count' => $refunds->count(),
        ];

        $cash = [
            'opening' => (float) $preview['opening_balance'],
            'sales' => (float) $preview['cash_received'],
            'refunds' => round($refunds->where('method_group', 'cash')->sum('amount'), 2),
            'added' => 0.0,
            'removed' => (float) $preview['amount_banked'],
            // Exactly the figure runSettlement() checks the count against.
            'expected' => round($preview['opening_balance'] + $preview['cash_received'], 2),
        ];

        return [
            'since' => $lastSettledAt,
            'sessionStart' => $lastSettledAt ?? $rows->last()['at'] ?? null,
            'latestSettlementId' => CashSettlementService::latestSettlement('tickets', null)?->id,
            'rows' => $rows,
            'summary' => $summary,
            'cash' => $cash,
            'terminals' => self::terminalReconciliation($rows, $ledger, $terminals),
            'settlements' => $includeHistory
                ? CashSettlement::where('scope', 'tickets')->whereNull('event_id')->with('performedBy')->latest('id')->limit(50)->get()
                : collect(),
            'movements' => $includeHistory
                ? CashBanking::where('scope', 'tickets')->whereNull('event_id')->with('recordedBy')->latest('id')->limit(50)->get()
                : collect(),
        ];
    }

    private static function orders(Carbon $since): Collection
    {
        $orders = collect(DB::table('ticket_orders')->where('created_at', '>', $since)->get());

        // Cash the settlement hasn't claimed yet always belongs to this session, whatever
        // its date (a backdated sale is still in today's drawer).
        $have = $orders->pluck('id')->flip();
        foreach (CashSettlementService::currentPeriodTransactions('tickets', null) as $o) {
            if (!isset($have[$o->id])) {
                $orders->push($o);
            }
        }

        $ids = $orders->pluck('id');
        $items = DB::table('ticket_order_items')->whereIn('ticket_order_id', $ids)->orderBy('id')
            ->get(['ticket_order_id', 'ticket_name', 'quantity', 'line_total'])->groupBy('ticket_order_id');
        $users = DB::table('users')->whereIn('id', $orders->pluck('sold_by')->filter()->unique())->pluck('name', 'id');

        return $orders->map(function ($o) use ($items, $users) {
            $o->items = $items->get($o->id, collect())->values();
            $o->operator_name = $o->sold_by ? ($users[$o->sold_by] ?? null) : null;
            return $o;
        });
    }

    /**
     * Ticket-sale card transactions from both terminal providers, normalised. Linkly keeps
     * the outcome in `status`; CBA SCI marks a completed attempt FINALISED and keeps the
     * outcome in result_financial_status. The ticket-sale marker lives in meta (a JSON
     * column, so it's read in PHP rather than matched in SQL).
     */
    private static function ledger(Carbon $since): Collection
    {
        $out = collect();
        $userNames = [];
        $name = function ($id) use (&$userNames) {
            if (!$id) {
                return null;
            }
            return $userNames[$id] ??= DB::table('users')->where('id', $id)->value('name');
        };
        $isTicket = function ($row) {
            if (($row->donation_type ?? null) === 'ticket_order') {
                return true;
            }
            $meta = is_string($row->meta) ? json_decode($row->meta, true) : (array) $row->meta;
            return ($meta['record_type'] ?? null) === 'ticket_order';
        };
        $metaOf = fn ($row) => (is_string($row->meta) ? json_decode($row->meta, true) : (array) $row->meta) ?: [];

        foreach (DB::table('linkly_transactions')->where('created_at', '>', $since)->get() as $t) {
            if (!$isTicket($t)) {
                continue;
            }
            $meta = $metaOf($t);
            $status = strtolower((string) $t->status);
            $out->push([
                'provider' => 'linkly',
                'id' => $t->id,
                'kind' => $t->txn_type === 'refund' ? 'refund' : 'purchase',
                'outcome' => in_array($status, ['approved', 'declined', 'cancelled', 'failed'], true) ? $status : 'pending',
                'order_id' => ($t->donation_type ?? null) === 'ticket_order' ? $t->donation_id : null,
                'terminal_id' => $t->eft_terminal_id,
                'amount' => (float) $t->amount,
                'ref' => $t->rrn ?: ($t->auth_code ?: $t->pos_txn_ref),
                'at' => Carbon::parse($t->created_at),
                'operator' => $name($t->initiated_by),
                'customer' => $meta['customer_name'] ?? null,
                'tickets' => collect($meta['cart'] ?? [])->pluck('name')->filter()->unique()->values()->all(),
                'channel' => $t->source_channel ?? null,
            ]);
        }

        foreach (DB::table('sci_transactions')->where('created_at', '>', $since)->get() as $t) {
            if (!$isTicket($t)) {
                continue;
            }
            $meta = $metaOf($t);
            $result = strtolower((string) $t->result_financial_status);
            $outcome = $t->status === 'FINALISED'
                ? (in_array($result, ['approved', 'declined', 'cancelled'], true) ? $result : 'failed')
                : 'pending';
            $out->push([
                'provider' => 'sci',
                'id' => $t->id,
                'kind' => $t->txn_type === 'refund' ? 'refund' : 'purchase',
                'outcome' => $outcome,
                'order_id' => ($t->donation_type ?? null) === 'ticket_order' ? $t->donation_id : null,
                'terminal_id' => $t->eft_terminal_id,
                'amount' => (float) $t->amount,
                'ref' => $t->sci_transaction_id ?: $t->client_ref,
                'at' => Carbon::parse($t->created_at),
                'operator' => $name($t->initiated_by),
                'customer' => $meta['customer_name'] ?? null,
                'tickets' => collect($meta['cart'] ?? [])->pluck('name')->filter()->unique()->values()->all(),
                'channel' => $t->source_channel ?? null,
            ]);
        }

        return $out;
    }

    /**
     * One line per terminal: EFTPOS orders the POS recorded vs card payments the terminal
     * approved (less approved refunds). A mismatch means a card payment went through
     * without an order, or an order exists without a matching approval. Terminal-reported
     * settlement totals aren't available to the app, so 'reported' is always null.
     */
    private static function terminalReconciliation(Collection $rows, Collection $ledger, Collection $terminals): array
    {
        $ids = $rows->where('method_group', 'eftpos')->pluck('terminal_id')
            ->merge($ledger->pluck('terminal_id'))->unique()->values();

        $lines = [];
        foreach ($ids as $tid) {
            $pos = $rows->where('type', 'order')->where('method_group', 'eftpos')->where('status', 'successful')->where('terminal_id', $tid);
            $approved = $ledger->where('terminal_id', $tid)->where('outcome', 'approved');
            $purchases = $approved->where('kind', 'purchase');
            $refunds = $approved->where('kind', 'refund');
            $terminalNet = round($purchases->sum('amount') - $refunds->sum('amount'), 2);
            $posTotal = round($pos->sum('amount'), 2);
            $lines[] = [
                'terminal' => $tid ? ($terminals[$tid]->label ?? 'Terminal #' . $tid) : 'Manual card entry',
                'pos_count' => $pos->count(),
                'pos_total' => $posTotal,
                'approved_count' => $purchases->count(),
                'refund_count' => $refunds->count(),
                'approved_total' => $terminalNet,
                // Keyed-in card payments never touch a terminal, so there's nothing to match.
                'difference' => $tid ? round($terminalNet - $posTotal, 2) : null,
                'declined_count' => $ledger->where('terminal_id', $tid)->where('kind', 'purchase')->whereIn('outcome', ['declined', 'failed'])->count(),
                'reported' => null,
            ];
        }

        $difference = round(array_sum(array_filter(array_column($lines, 'difference'), fn ($d) => $d !== null)), 2);

        return ['lines' => $lines, 'difference' => $difference, 'has_card' => !empty($lines)];
    }
}
