@extends('admin.layouts.app')

{{-- Finance › Reports — money received per day / week / month for a type over the selected
     financial year, with Excel / PDF (the same figures as Finance › Overview). Operational
     reports (events, pooja bookings, inventory, staff) are on their own modules.
     Data: SalaryController::reports(). --}}

@section('title', 'Reports')

@php
    $money = fn ($v, $dp = 2) => \App\Services\AdminDashboard::money((float) $v, $dp);
    $n = fn ($v) => number_format((float) $v);
    $grainNames = ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'];
    $periodUnit = ['day' => 'Day', 'week' => 'Week', 'month' => 'Month'][$txGrain];
    $periodQ = ['fy' => $txFy];
    $typeLabel = $txType === '' ? 'Everything'
        : (\App\Services\TransactionReport::TYPES[$txType] ?? optional($txEvents->firstWhere('event_id', (int) $txType))->event_name ?? 'Event');
    $exportQ = array_filter(['date_from' => $txFrom, 'date_to' => $txTo, 'grain' => $txGrain, 'event_id' => $txType ?: null]);

    $tab = 'transactions';
@endphp

@section('appbar-tools')
    @include('admin.partials.fy-picker', ['fy' => $txFy, 'action' => route('admin.reports.index'), 'keep' => array_filter(['tab' => $tab, 'type' => $txType, 'grain' => $txGrain])])
@endsection

@section('content')
<div class="dash">
    {{-- ═════════════ Transactions report ═════════════ --}}
    <div class="adm-pane {{ $tab === 'transactions' ? 'is-active' : '' }}" data-pane="transactions">
        <form class="adm-toolbar" method="get" action="{{ route('admin.reports.index') }}" data-autosubmit>
            @foreach($periodQ as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <input type="hidden" name="tab" value="transactions">
            <label class="adm-filter {{ $txType !== '' ? 'is-set' : '' }}"><span>Type</span>
                <select name="type" aria-label="Type">
                    <option value="">Everything</option>
                    <option value="donations" @selected($txType === 'donations')>All donations</option>
                    @foreach(\App\Services\TransactionReport::TYPES as $k => $v)
                        <option value="{{ $k }}" @selected($txType === $k)>{{ $v }}</option>
                    @endforeach
                    @if($txEvents->isNotEmpty())
                    <optgroup label="One event">
                        @foreach($txEvents as $e)
                            <option value="{{ $e->event_id }}" @selected($txType === (string) $e->event_id)>{{ $e->event_name }}</option>
                        @endforeach
                    </optgroup>
                    @endif
                </select>
            </label>
            <nav class="dash-seg" aria-label="Group by">
                @foreach($grainNames as $key => $label)
                    <a href="{{ route('admin.reports.index', array_filter(array_merge($periodQ, ['tab' => 'transactions', 'type' => $txType, 'grain' => $key]))) }}" class="{{ $txGrain === $key ? 'is-active' : '' }}">{{ $label }}</a>
                @endforeach
            </nav>
            <span class="adm-toolbar__spacer"></span>
            <a href="{{ route('admin.transactions.export.excel', $exportQ) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
            <a href="{{ route('admin.transactions.export.pdf', $exportQ) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
        </form>

        <section class="dash-grid">
            @foreach($txByType as $i => $t)
            <a class="dash-kpi" href="{{ route('admin.reports.index', array_filter(array_merge($periodQ, ['tab' => 'transactions', 'type' => $t['key'], 'grain' => $txGrain]))) }}">
                <span class="dash-kpi__icon tone-{{ ['blue', 'green', 'violet'][$i] ?? 'slate' }}"><i class="bi {{ ['events' => 'bi-stars', 'general' => 'bi-bank', 'tickets' => 'bi-ticket-perforated'][$t['key']] }}"></i></span>
                <span class="dash-kpi__label">{{ $t['label'] }}</span>
                <span class="dash-kpi__value">{{ $money($t['total'], 0) }}</span>
                <span class="dash-kpi__sub">Received in this year</span>
            </a>
            @endforeach
            <div class="dash-kpi">
                <span class="dash-kpi__icon tone-slate"><i class="bi bi-hourglass-split"></i></span>
                <span class="dash-kpi__label">Still owed</span>
                <span class="dash-kpi__value">{{ $money($txReport['totals']['owed'], 0) }}</span>
                <span class="dash-kpi__sub">On {{ strtolower($typeLabel) }} made in this year</span>
            </div>
        </section>

        <article class="dash-card" id="periodReport">
            <header class="dash-card__head">
                <h2><i class="bi bi-table"></i> {{ $grainNames[$txGrain] }} report · {{ $typeLabel }}</h2>
                <span class="dash-card__hint">@if($txFrom){{ \App\Services\FinancialYear::label($txFy) }} · {{ \Carbon\Carbon::parse($txFrom)->format('j M Y') }} – {{ \Carbon\Carbon::parse($txTo)->format('j M Y') }}@else All years @endif</span>
            </header>
            @if(count($txReport['rows']))
            <div class="dash-table-wrap">
                <table class="dash-table" id="periodTable">
                    <thead>
                        <tr>
                            <th>{{ $periodUnit }}</th>
                            <th class="num">Payments</th>
                            <th class="num">Received</th>
                            @foreach($txReport['columns'] as $m)
                                <th class="num">{{ \App\Services\TransactionReport::methodLabel($m) }}</th>
                            @endforeach
                            <th class="num">Still owed</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($txReport['rows'] as $b)
                        <tr>
                            <td><a href="{{ route('admin.transactions.index', array_filter(['fy' => \App\Services\FinancialYear::of($b['from']), 'from' => $b['from'], 'to' => $b['to'], 'tab' => 'list', 'type' => in_array($txType, ['donations'], true) ? null : ($txType ?: null)])) }}" title="See these transactions">{{ $b['label'] }}</a></td>
                            <td class="num">{{ $n($b['count']) }}</td>
                            <td class="num"><strong>{{ $money($b['received']) }}</strong></td>
                            @foreach($txReport['columns'] as $m)
                                <td class="num {{ ($b['methods'][$m] ?? 0) > 0 ? '' : 'muted' }}">{{ ($b['methods'][$m] ?? 0) > 0 ? $money($b['methods'][$m]) : '—' }}</td>
                            @endforeach
                            <td class="num {{ $b['owed'] > 0 ? '' : 'muted' }}">{{ $b['owed'] > 0 ? $money($b['owed']) : '—' }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>Total</td>
                            <td class="num">{{ $n($txReport['totals']['count']) }}</td>
                            <td class="num">{{ $money($txReport['totals']['received']) }}</td>
                            @foreach($txReport['columns'] as $m)
                                <td class="num">{{ $money($txReport['totals']['methods'][$m]) }}</td>
                            @endforeach
                            <td class="num">{{ $money($txReport['totals']['owed']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @else
                <p class="dash-empty"><i class="bi bi-inbox"></i> Nothing received or owed for {{ strtolower($typeLabel) }} in this year.</p>
            @endif
        </article>
    </div>
</div>
@endsection

@section('page-js')
<script>
(function () {
    document.querySelectorAll('.adm-tabs [data-tab]').forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            const tab = link.dataset.tab;
            document.querySelectorAll('.adm-tabs [data-tab]').forEach(l => { l.classList.toggle('is-active', l === link); l.setAttribute('aria-selected', l === link ? 'true' : 'false'); });
            document.querySelectorAll('.adm-pane').forEach(p => p.classList.toggle('is-active', p.dataset.pane === tab));
            document.querySelectorAll('[data-fy-form] input[name="tab"]').forEach(i => i.value = tab);
            history.replaceState(null, '', link.href);
        });
    });
    document.querySelectorAll('form[data-autosubmit] select').forEach(s => s.addEventListener('change', () => s.form.submit()));
})();
</script>
@endsection
