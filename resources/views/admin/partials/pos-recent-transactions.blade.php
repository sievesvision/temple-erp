{{-- Counter staff (pos-level coordinators): this event's transactions from the last N days
     (Event settings → Donation Counter), read-only. They never settle the till. Rendered
     into the counter page and re-fetched each time the page is opened
     (PosDonationController::recentTransactions). Needs $rows, $days, $currency, $editBase. --}}
<div class="pos-panel pos-recent">
    <div class="pos-panel-head">
        <div class="pos-pending-title">
            <h2>Transactions</h2>
            <p>This event’s donations from the last {{ $days }} {{ $days === 1 ? 'day' : 'days' }}.</p>
        </div>
        <div class="pos-pending-stats">
            <div><span>Donations</span><strong>{{ $rows->count() }}</strong></div>
            <div><span>Received</span><strong>{{ $currency }} {{ number_format((float) $rows->sum(fn ($r) => $r->payment_status === 'Paid' && (float) ($r->total_paid ?? 0) <= 0 ? (float) $r->amount : (float) ($r->total_paid ?? 0)), 2) }}</strong></div>
        </div>
    </div>
    @if($rows->isEmpty())
        <div class="pos-recent-empty">Nothing recorded in the last {{ $days }} {{ $days === 1 ? 'day' : 'days' }}.</div>
    @else
    <div class="pos-recent-scroll">
        <table class="pos-recent-table">
            <thead><tr><th>When</th><th>Donor</th><th>Method</th><th>Status</th><th class="num">Amount</th><th></th></tr></thead>
            <tbody>
            @foreach($rows as $r)
                @php
                    // Same rule as the Pending list: only Pending / Partially Paid still owe money.
                    $owed = in_array($r->donation_status, ['Pending', 'Partially Paid'], true) ? (float) ($r->outstanding_balance ?? 0) : 0;
                    $status = match (true) {
                        $owed <= 0.004 => 'Paid',
                        ((float) ($r->total_paid ?? 0)) > 0 => 'Part paid',
                        $r->payment_status === 'Pledge' => 'Pledge',
                        default => 'Awaiting',
                    };
                @endphp
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('d M, g:i A') }}</td>
                    <td>{{ $r->display_name }}</td>
                    <td>{{ $r->payment_method ?: '—' }}</td>
                    <td><span class="pos-recent-badge {{ $status === 'Paid' ? 'paid' : 'owed' }}">{{ $status }}</span></td>
                    <td class="num">{{ $currency }} {{ number_format((float) $r->amount, 2) }}</td>
                    <td class="num">
                        @if($owed > 0.004 && $r->donation_type === 'guest')
                            <a class="pos-recent-pay" href="{{ $editBase }}?edit_id={{ $r->id }}">Take payment</a>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
