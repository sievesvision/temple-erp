@extends('admin.layouts.app')

{{-- Settings › Card terminals › Terminal log — every Linkly / CBA terminal attempt for the
     period. Approvals already show as Paid transactions; this page is for checking how the
     terminals behave (declines, cancellations), not for revenue. --}}

@section('title', 'Card terminal log')

@php
    $n = fn ($v) => number_format((float) $v);
    $periodQ = $preset === 'all' ? ['period' => 'all'] : ($preset ? ['period' => $preset] : ['period' => 'custom', 'from' => $from, 'to' => $to]);
    $listQ = array_filter(['event_id' => $filters['event_id'], 'operator_id' => $filters['operator_id'], 'provider' => $provider]);
@endphp

@section('appbar-tools')
    @include('admin.partials.period-picker', ['action' => route('admin.transactions.terminals'), 'keep' => $listQ, 'allowAll' => true])
    <a href="{{ route('admin.settings', ['panel' => 'eft-terminal']) }}" class="btn btn-outline-secondary"><i class="bi bi-gear me-1"></i>Terminal settings</a>
@endsection

@section('content')
<div class="dash">
    <section class="dash-kpis" aria-label="Terminal health">
        <div class="dash-kpi">
            <span class="dash-kpi__icon tone-blue"><i class="bi bi-credit-card-2-front"></i></span>
            <span class="dash-kpi__label">Approval rate</span>
            <span class="dash-kpi__value {{ $health['rate'] === null ? 'dash-kpi__value--empty' : '' }}">{{ $health['rate'] === null ? '—' : rtrim(rtrim(number_format($health['rate'], 1), '0'), '.') . '%' }}</span>
            <span class="dash-kpi__sub">{{ $label }}</span>
        </div>
        <div class="dash-kpi">
            <span class="dash-kpi__icon tone-green"><i class="bi bi-check2-circle"></i></span>
            <span class="dash-kpi__label">Approved</span>
            <span class="dash-kpi__value">{{ $n($health['approved']) }}</span>
            <span class="dash-kpi__sub">Already counted as Paid transactions</span>
        </div>
        <div class="dash-kpi">
            <span class="dash-kpi__icon tone-red"><i class="bi bi-x-octagon"></i></span>
            <span class="dash-kpi__label">Declined</span>
            <span class="dash-kpi__value">{{ $n($health['declined']) }}</span>
            <span class="dash-kpi__sub">Refused by the bank or card</span>
        </div>
        <div class="dash-kpi">
            <span class="dash-kpi__icon tone-amber"><i class="bi bi-slash-circle"></i></span>
            <span class="dash-kpi__label">Cancelled</span>
            <span class="dash-kpi__value">{{ $n($health['cancelled']) }}</span>
            <span class="dash-kpi__sub">Stopped at the terminal</span>
        </div>
    </section>

    <form class="adm-toolbar" method="get" action="{{ route('admin.transactions.terminals') }}" data-autosubmit>
        @foreach($periodQ as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <label class="adm-filter {{ $provider ? 'is-set' : '' }}"><span>Provider</span>
            <select name="provider" aria-label="Provider">
                <option value="">Any</option>
                <option value="linkly" @selected($provider === 'linkly')>Linkly Cloud</option>
                <option value="cba_sci" @selected($provider === 'cba_sci')>CBA Smart Terminal</option>
            </select>
        </label>
        <label class="adm-filter {{ $filters['event_id'] ? 'is-set' : '' }}"><span>Where</span>
            <select name="event_id" aria-label="Event">
                <option value="">Anywhere</option>
                <option value="tickets" @selected($filters['event_id'] === 'tickets')>Ticket sales</option>
                @foreach($events as $e)
                    <option value="{{ $e->event_id }}" @selected((string) $filters['event_id'] === (string) $e->event_id)>{{ $e->event_name }}</option>
                @endforeach
            </select>
        </label>
        <label class="adm-filter {{ $filters['operator_id'] ? 'is-set' : '' }}"><span>Operator</span>
            <select name="operator_id" aria-label="Operator">
                <option value="">Anyone</option>
                @foreach($operators as $op)
                    <option value="{{ $op->id }}" @selected((string) $filters['operator_id'] === (string) $op->id)>{{ $op->name }}</option>
                @endforeach
            </select>
        </label>
        @if($listQ)
            <a class="adm-clear" href="{{ route('admin.transactions.terminals', $periodQ) }}"><i class="bi bi-x-circle me-1"></i>Clear filters</a>
        @endif
        <noscript><button type="submit" class="btn btn-primary btn-sm">Apply</button></noscript>
    </form>

    <article class="dash-card dash-card--flush">
        <div class="dash-table-wrap">
            <table class="dash-table" id="gatewayTable" data-noun="terminal attempts">
                <thead>
                    <tr><th>Date</th><th>Where</th><th>Provider</th><th>Terminal</th><th>Type</th><th class="num">Amount</th><th>Outcome</th><th>Operator</th></tr>
                </thead>
                <tbody>
                    @forelse($gateway as $row)
                    @php
                        // CBA SCI marks every completed attempt FINALISED and keeps the real
                        // outcome in result_financial_status — show that outcome.
                        $status = strtoupper((string) ($row->txn->result_financial_status ?? '') ?: (string) ($row->txn->status ?? ''));
                        $sb = $status === 'APPROVED' ? 'green' : (in_array($status, ['DECLINED', 'FAILED'], true) ? 'red' : ($status === 'CANCELLED' ? 'amber' : 'slate'));
                    @endphp
                    <tr>
                        <td class="text-nowrap" data-order="{{ $row->created_at?->timestamp }}">{{ $row->created_at?->format('j M Y') }}<small class="d-block text-muted">{{ $row->created_at?->format('g:i a') }}</small></td>
                        <td>{{ $row->txn->event?->event_name ?? 'Pooja Portal (Tickets)' }}</td>
                        <td>{{ $row->provider === 'linkly' ? 'Linkly Cloud' : 'CBA Smart Terminal' }}</td>
                        <td class="muted">{{ $row->txn->eftTerminal?->label ?? '—' }}</td>
                        <td class="text-capitalize muted">{{ strtolower($row->txn->txn_type ?? '') }}</td>
                        <td class="num">{{ \App\Services\AdminDashboard::money((float) ($row->txn->amount ?? 0), 2) }}</td>
                        <td><span class="dash-badge dash-badge--{{ $sb }}">{{ $status ? ucfirst(strtolower($status)) : '—' }}</span></td>
                        <td class="muted">{{ $row->txn->initiator?->name ?? '—' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="dash-empty">No card terminal activity for this period and these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </article>
</div>
@endsection

@section('page-js')
<script>
document.querySelectorAll('form[data-autosubmit] select').forEach(s => s.addEventListener('change', () => s.form.submit()));
$(function () {
    if ($('#gatewayTable tbody tr td').length > 1) {
        $('#gatewayTable').DataTable({ pageLength: 25, order: [], autoWidth: false, language: { search: '', searchPlaceholder: 'Search…' } });
    }
});
</script>
@endsection
