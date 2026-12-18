{{-- Financial year selector for the top bar (@section('appbar-tools')) — the one period
     control on Transactions, Tickets, Donations and Reports. Changing it reloads the page
     for that year. Narrower dates (a month, a date range) are filters on the list itself.

     $fy      the selected start year (int) or 'all'
     $action  the URL the form submits to          $keep  extra query params to keep --}}
@php
    $keep = array_filter($keep ?? [], fn ($v) => $v !== null && $v !== '');
    $fyRange = $fy === 'all' ? null : \App\Services\FinancialYear::range($fy);
@endphp
<form class="adm-period" method="get" action="{{ $action }}" data-fy-form>
    @foreach($keep as $k => $v)
        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
    @endforeach
    <label class="adm-period__select">
        <i class="bi bi-calendar3" aria-hidden="true"></i>
        <select name="fy" aria-label="Financial year" onchange="this.form.submit()">
            @foreach(\App\Services\FinancialYear::options() as $y => $label)
                <option value="{{ $y }}" @selected($fy === $y)>{{ $label }}</option>
            @endforeach
            <option value="all" @selected($fy === 'all')>All years</option>
        </select>
    </label>
    @if($fyRange)
        <span class="adm-period__range">{{ \Carbon\Carbon::parse($fyRange[0])->format('j M Y') }} – {{ \Carbon\Carbon::parse($fyRange[1])->format('j M Y') }}</span>
    @endif
    <noscript><button type="submit" class="btn btn-primary btn-sm">Show</button></noscript>
</form>
