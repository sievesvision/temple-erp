@extends('admin.layouts.app')

{{-- Operations › Slots & blocks — what the counter, the website and devotees can book.
     Data: BookingSlotsController::index(). --}}

@section('title', 'Slots & blocks')

@section('page-css')
<style>
    .slot-layout { display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(340px, 1fr); gap: 16px; align-items: start; }
    @media (max-width: 1100px) { .slot-layout { grid-template-columns: 1fr; } }
    .slot-grid { width: 100%; border-collapse: separate; border-spacing: 6px; }
    .slot-grid th { font-size: 12px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: #475569; text-align: center; }
    .slot-grid th[scope="row"] { text-align: left; text-transform: none; letter-spacing: 0; font-size: 13px; font-weight: 600; white-space: nowrap; padding-right: 6px; }
    .slot-cell { display: block; margin: 0; }
    .slot-cell input { position: absolute; opacity: 0; pointer-events: none; }
    .slot-cell span { display: flex; align-items: center; justify-content: center; height: 38px; border-radius: 8px; border: 1px solid #e2e8f0; background: #f1f5f9; color: #94a3b8; font-size: 12px; font-weight: 700; cursor: pointer; user-select: none; }
    .slot-cell input:checked + span { background: #dcfce7; border-color: #86efac; color: #166534; }
    .slot-cell input:focus-visible + span { outline: 2px solid #2563eb; outline-offset: 1px; }
    .slot-cell input:disabled + span { cursor: default; }
    .slot-legend { display: flex; gap: 18px; font-size: 12px; color: #475569; }
    .slot-legend i { display: inline-block; width: 12px; height: 12px; border-radius: 3px; vertical-align: -2px; margin-right: 6px; }
    .block-row { display: flex; align-items: center; gap: 12px; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 10px; }
    .block-row + .block-row { margin-top: 8px; }
    .block-row__edge { width: 6px; align-self: stretch; border-radius: 4px; background: #ef4444; }
    .block-row__edge.is-priest { background: #a855f7; }
    .block-row__text { flex: 1; min-width: 0; display: flex; flex-direction: column; }
    .block-row__text small { color: #64748b; }
    .slot-col-btn { border: 0; background: transparent; padding: 0; font: inherit; color: inherit; text-transform: inherit; letter-spacing: inherit; cursor: pointer; }
    .slot-col-btn:hover { color: #2563eb; }
</style>
@endsection

@section('appbar-tools')
    <a href="{{ route('admin.bookings.index') }}" class="btn btn-outline-secondary"><i class="bi bi-calendar-week me-1"></i>Pooja bookings</a>
@endsection

@section('content')
<div class="dash">
    @include('admin.partials.flash')

    @if(session('block_conflicts'))
    <section class="adm-banner" style="border-color:#fcd34d;background:#fffbeb">
        <div>
            <strong><i class="bi bi-exclamation-triangle me-1"></i>{{ count(session('block_conflicts')) }} existing booking(s) fall inside that block</strong>
            <small>@foreach(session('block_conflicts') as $c){{ $c['text'] }}@if(!$loop->last) · @endif @endforeach</small>
            <small>Reschedule them from Pooja bookings, or add the block anyway — they stay booked until you move them.</small>
        </div>
    </section>
    @endif

    <section class="slot-layout">
        {{-- Weekly pattern --}}
        <article class="dash-card">
            <header class="dash-card__head"><h2><i class="bi bi-calendar2-week"></i> Weekly slots</h2></header>
            <p class="dash-card__hint">Tap a cell to open or close that slot. Repeats every week. Tap a day's name to open or close the whole day.</p>
            <form method="POST" action="{{ route('admin.booking-slots.weekly') }}" id="weeklyForm">
                @csrf
                <div class="adm-toolbar mb-3" style="box-shadow:none;padding:0;border:0;background:transparent">
                    <div class="adm-filter"><label for="slot_minutes">Slot length</label>
                        <select name="slot_minutes" id="slot_minutes" class="form-select" @disabled(!$canEdit)>
                            @foreach([15, 30, 45, 60, 90, 120] as $m)<option value="{{ $m }}" @selected($slotMinutes == $m)>{{ $m }} minutes</option>@endforeach
                        </select></div>
                    <div class="adm-filter"><label for="min_notice_hours">Book at least</label>
                        <select name="min_notice_hours" id="min_notice_hours" class="form-select" @disabled(!$canEdit)>
                            @foreach([0 => 'Any time before', 1 => '1 hour ahead', 2 => '2 hours ahead', 4 => '4 hours ahead', 12 => '12 hours ahead', 24 => '1 day ahead', 48 => '2 days ahead'] as $h => $label)<option value="{{ $h }}" @selected($minNotice == $h)>{{ $label }}</option>@endforeach
                        </select></div>
                    <div class="adm-filter"><label for="max_days_ahead">Book up to</label>
                        <select name="max_days_ahead" id="max_days_ahead" class="form-select" @disabled(!$canEdit)>
                            @foreach([7 => '1 week ahead', 14 => '2 weeks ahead', 30 => '1 month ahead', 60 => '2 months ahead', 90 => '3 months ahead', 180 => '6 months ahead', 365 => '1 year ahead'] as $d => $label)<option value="{{ $d }}" @selected($maxDays == $d)>{{ $label }}</option>@endforeach
                            @unless(in_array($maxDays, [7, 14, 30, 60, 90, 180, 365]))<option value="{{ $maxDays }}" selected>{{ $maxDays }} days ahead</option>@endunless
                        </select></div>
                </div>

                <div style="overflow-x:auto">
                    <table class="slot-grid">
                        <thead><tr><th></th>
                            @foreach($weekdays as $d => $name)<th><button type="button" class="slot-col-btn" data-col="{{ $d }}" @disabled(!$canEdit)>{{ $name }}</button></th>@endforeach
                        </tr></thead>
                        <tbody>
                        @foreach($gridTimes as $time)
                            <tr>
                                <th scope="row">{{ \App\Services\BookingSlots::label($time) }}</th>
                                @foreach($weekdays as $d => $name)
                                    @php $open = in_array($time, $weekly[$d] ?? [], true); @endphp
                                    <td><label class="slot-cell" title="{{ $name }} {{ \App\Services\BookingSlots::label($time) }}">
                                        <input type="checkbox" name="slots[{{ $d }}][]" value="{{ $time }}" data-col="{{ $d }}" @checked($open) @disabled(!$canEdit)>
                                        <span>{{ $open ? 'Open' : 'Closed' }}</span>
                                    </label></td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="d-flex align-items-center justify-content-between mt-3 flex-wrap gap-2">
                    <div class="slot-legend"><span><i style="background:#dcfce7;border:1px solid #86efac"></i>Open</span><span><i style="background:#f1f5f9;border:1px solid #e2e8f0"></i>Closed</span></div>
                    @if($canEdit)<button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Save weekly slots</button>@endif
                </div>
            </form>
        </article>

        {{-- One-off blocks --}}
        <article class="dash-card">
            <header class="dash-card__head"><h2><i class="bi bi-slash-circle"></i> Block a date or time</h2></header>
            @if($canEdit)
            <form method="POST" action="{{ route('admin.booking-slots.blocks.store') }}" class="d-flex flex-column gap-2" id="blockForm">
                @csrf
                @if(session('block_conflicts'))<input type="hidden" name="confirm_conflicts" value="1">@endif
                <div class="row g-2">
                    <div class="col-6"><label class="form-label small fw-bold mb-1" for="b_start">From</label><input type="date" name="start_date" id="b_start" class="form-control" value="{{ old('start_date', now()->toDateString()) }}" required></div>
                    <div class="col-6"><label class="form-label small fw-bold mb-1" for="b_end">To</label><input type="date" name="end_date" id="b_end" class="form-control" value="{{ old('end_date') }}" placeholder="Same day"></div>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="all_day" value="1" id="b_all_day" @checked(old('all_day', '1'))>
                    <label class="form-check-label" for="b_all_day">All day</label>
                </div>
                <div class="row g-2" id="b_times">
                    <div class="col-6"><label class="form-label small fw-bold mb-1" for="b_from">From time</label><input type="time" name="start_time" id="b_from" class="form-control" value="{{ old('start_time', '12:00') }}"></div>
                    <div class="col-6"><label class="form-label small fw-bold mb-1" for="b_to">To time</label><input type="time" name="end_time" id="b_to" class="form-control" value="{{ old('end_time', '13:00') }}"></div>
                </div>
                <div><label class="form-label small fw-bold mb-1" for="b_priest">Applies to</label>
                    <select name="priest_id" id="b_priest" class="form-select">
                        <option value="">All priests (the slot closes)</option>
                        @foreach($priests as $p)<option value="{{ $p->priest_id }}" @selected(old('priest_id') == $p->priest_id)>Only {{ $p->name }}</option>@endforeach
                    </select></div>
                <div><label class="form-label small fw-bold mb-1" for="b_reason">Reason <span class="text-muted fw-normal">(shown at the counter)</span></label>
                    <input type="text" name="reason" id="b_reason" class="form-control" maxlength="255" value="{{ old('reason') }}" placeholder="e.g. Festival — no private poojas" required></div>
                <button type="submit" class="btn btn-dark">{{ session('block_conflicts') ? 'Add block anyway' : 'Add block' }}</button>
            </form>
            @endif

            <h3 class="h6 mt-4 mb-2 text-uppercase text-muted" style="font-size:12px;letter-spacing:.05em">Upcoming blocks</h3>
            @forelse($blocks as $block)
                <div class="block-row">
                    <span class="block-row__edge {{ $block->priest_id ? 'is-priest' : '' }}"></span>
                    <span class="block-row__text"><strong>{{ \App\Services\BookingSlots::describeBlock($block) }}</strong><small>{{ $block->priest_name ? 'Only ' . $block->priest_name . ' · ' : 'All priests · ' }}{{ $block->reason }}</small></span>
                    @if($canEdit)
                    <form method="POST" action="{{ route('admin.booking-slots.blocks.destroy', $block->id) }}" onsubmit="return confirm('Remove this block?');">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                    </form>
                    @endif
                </div>
            @empty
                <p class="text-muted small mb-0">No blocks coming up.</p>
            @endforelse

            <h3 class="h6 mt-4 mb-2 text-uppercase text-muted" style="font-size:12px;letter-spacing:.05em">Priest leave</h3>
            @forelse($leave as $l)
                <div class="block-row">
                    <span class="block-row__edge is-priest"></span>
                    <span class="block-row__text"><strong>{{ \Carbon\Carbon::parse($l->start_date)->format('D j M') }}@if($l->end_date !== $l->start_date) – {{ \Carbon\Carbon::parse($l->end_date)->format('D j M') }}@endif</strong><small>{{ $l->name }} · approved leave</small></span>
                </div>
            @empty
                <p class="text-muted small mb-0">No approved leave coming up.</p>
            @endforelse
            <p class="text-muted small mt-3 mb-0">Approved leave comes from <a href="{{ route('admin.leaves.index') }}">Leaves</a> and blocks only that priest.</p>
        </article>
    </section>
</div>
@endsection

@section('page-js')
<script>
(function () {
    document.querySelectorAll('.slot-cell input').forEach(function (cb) {
        cb.addEventListener('change', function () { cb.nextElementSibling.textContent = cb.checked ? 'Open' : 'Closed'; });
    });
    document.querySelectorAll('.slot-col-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const boxes = document.querySelectorAll('.slot-cell input[data-col="' + btn.dataset.col + '"]');
            const open = !Array.from(boxes).every(function (b) { return b.checked; });
            boxes.forEach(function (b) { b.checked = open; b.nextElementSibling.textContent = open ? 'Open' : 'Closed'; });
        });
    });
    const allDay = document.getElementById('b_all_day');
    if (allDay) {
        const sync = function () { document.getElementById('b_times').classList.toggle('d-none', allDay.checked); };
        allDay.addEventListener('change', sync);
        sync();
    }
})();
</script>
@endsection
