{{-- Period picker for the top bar (@section('appbar-tools')). One control on every page
     that shows money for a period: a preset applies at once, "Custom dates…" reveals the
     two date fields and an Apply button.

     $preset  preset key, 'all' or null (custom)     $from / $to  Y-m-d or null
     $action  the URL the form submits to            $keep        extra query params to keep
     $allowAll  offer "All time" (default false) --}}
@php
    $keep = array_filter($keep ?? [], fn ($v) => $v !== null && $v !== '');
    $allowAll = $allowAll ?? false;
    $isCustom = !$preset;
@endphp
<form class="adm-period" method="get" action="{{ $action }}" data-period-form>
    @foreach($keep as $k => $v)
        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
    @endforeach
    <label class="adm-period__select">
        <i class="bi bi-calendar3" aria-hidden="true"></i>
        <select name="period" aria-label="Period" data-period>
            @foreach(\App\Services\TransactionReport::PRESETS as $key => $label)
                <option value="{{ $key }}" @selected($preset === $key)>{{ $label }}</option>
            @endforeach
            @if($allowAll)
                <option value="all" @selected($preset === 'all')>All time</option>
            @endif
            <option value="custom" @selected($isCustom)>Custom dates…</option>
        </select>
    </label>
    <span class="adm-period__custom" data-custom @unless($isCustom) hidden @endunless>
        <input type="date" name="from" value="{{ $from }}" aria-label="From date" @unless($isCustom) disabled @endunless>
        <span class="adm-period__to">to</span>
        <input type="date" name="to" value="{{ $to }}" aria-label="To date" @unless($isCustom) disabled @endunless>
        <button type="submit" class="btn btn-primary btn-sm">Apply</button>
    </span>
</form>
@once
@push('admin-ui')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-period-form]').forEach(function (form) {
        const select = form.querySelector('[data-period]');
        const custom = form.querySelector('[data-custom]');
        const inputs = custom.querySelectorAll('input');
        select.addEventListener('change', function () {
            if (select.value === 'custom') {
                custom.hidden = false;
                inputs.forEach(i => i.disabled = false);
                inputs[0].focus();
                return;
            }
            inputs.forEach(i => i.disabled = true);
            form.submit();
        });
    });
});
</script>
@endpush
@endonce
