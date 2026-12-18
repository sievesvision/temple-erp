@extends('admin.layouts.app')

{{-- Organisation › Temple members — the register and yearly subscriptions.
     Data: TempleMemberController::index(). Views: Members · Subscriptions · Membership types. --}}

@section('title', 'Temple members')

@php
    $money = fn ($v, $dp = 0) => \App\Services\AdminDashboard::money((float) $v, $dp);
    $n = fn ($v) => number_format((float) $v);
    $subBadge = fn ($s) => match ($s) { 'Paid' => 'green', 'Waived' => 'blue', 'Part paid' => 'amber', 'Unpaid' => 'red', default => 'slate' };
    $paidPct = $billable->count() ? round(100 * $paid->count() / $billable->count()) : null;
    $histMax = max(1, $history->max('paid'));
@endphp

@section('appbar-tools')
    <form method="get" action="{{ route('admin.members.index') }}" class="m-0">
        <label class="adm-period__select"><i class="bi bi-calendar3"></i>
            <select name="year" aria-label="Membership year" onchange="this.form.submit()">
                @foreach($years as $y)<option value="{{ $y }}" @selected($y === $year)>{{ \App\Http\Controllers\TempleMemberController::yearLabel($y) }}</option>@endforeach
            </select>
        </label>
    </form>
    <a href="{{ route('admin.members.export', ['year' => $year]) }}" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i>Export</a>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#memberModal" data-member="{}"><i class="bi bi-person-plus me-1"></i>Add member</button>
@endsection

@section('content')
<div class="dash">
    @include('admin.partials.flash')

    <section class="dash-kpis">
        <div class="dash-kpi"><span class="dash-kpi__icon tone-blue"><i class="bi bi-person-vcard"></i></span><span class="dash-kpi__label">Active members</span><span class="dash-kpi__value">{{ $n($active->count()) }}</span><span class="dash-kpi__sub">{{ $n($active->where('is_life', 1)->count()) }} life · {{ $n($members->count() - $active->count()) }} resigned or deceased</span></div>
        <div class="dash-kpi"><span class="dash-kpi__icon tone-green"><i class="bi bi-check2-circle"></i></span><span class="dash-kpi__label">Paid for {{ $yearLabel }}</span><span class="dash-kpi__value">{{ $n($paid->count()) }}<small>/{{ $n($billable->count()) }}</small></span>
            @if($paidPct !== null)<span class="dash-progress"><span style="width:{{ $paidPct }}%"></span></span>@endif
            <span class="dash-kpi__sub">{{ $paidPct !== null ? $paidPct . '% of members who pay yearly' : 'No yearly members yet' }}</span></div>
        <div class="dash-kpi"><span class="dash-kpi__icon tone-violet"><i class="bi bi-cash-coin"></i></span><span class="dash-kpi__label">Collected</span><span class="dash-kpi__value">{{ $money($collected) }}</span><span class="dash-kpi__sub">Subscriptions for {{ $yearLabel }}</span></div>
        <div class="dash-kpi"><span class="dash-kpi__icon tone-amber"><i class="bi bi-hourglass-split"></i></span><span class="dash-kpi__label">Still to collect</span><span class="dash-kpi__value {{ $outstanding > 0 ? '' : 'dash-kpi__value--empty' }}">{{ $money($outstanding) }}</span><span class="dash-kpi__sub">{{ $n($billable->count() - $paid->count()) }} members not yet paid</span></div>
    </section>

    @if($notRaised > 0)
    <section class="adm-banner">
        <div><strong>{{ $n($notRaised) }} active {{ $notRaised === 1 ? 'member has' : 'members have' }} no {{ $yearLabel }} subscription yet.</strong><small>Raising creates an Unpaid subscription at their membership type's fee, so the year can be tracked and chased.</small></div>
        <form method="post" action="{{ route('admin.members.raise') }}">@csrf<input type="hidden" name="year" value="{{ $year }}"><button class="btn btn-primary btn-sm"><i class="bi bi-receipt me-1"></i>Raise {{ $yearLabel }} subscriptions</button></form>
    </section>
    @endif

    <nav class="adm-tabs" role="tablist">
        <button type="button" class="is-active" data-view="members"><i class="bi bi-people"></i>Members <span class="adm-tabs__count">{{ $n($members->count()) }}</span></button>
        <button type="button" data-view="subs"><i class="bi bi-receipt"></i>Subscriptions {{ $yearLabel }}</button>
        <button type="button" data-view="types"><i class="bi bi-tags"></i>Membership types</button>
    </nav>

    <div class="adm-pane is-active" data-pane="members">
        <div class="adm-toolbar" id="memberFilters">
            <label class="adm-filter"><span>Type</span><select data-col="3"><option value="">Any</option>@foreach($types as $t)<option>{{ $t->name }}</option>@endforeach</select></label>
            <label class="adm-filter"><span>Status</span><select data-col="4"><option value="">Any</option>@foreach(\App\Http\Controllers\TempleMemberController::STATUSES as $s)<option>{{ $s }}</option>@endforeach</select></label>
            <label class="adm-filter"><span>{{ $yearLabel }}</span><select data-col="5"><option value="">Any</option><option>Paid</option><option>Part paid</option><option>Unpaid</option><option>Waived</option><option>Not raised</option><option>Life</option></select></label>
        </div>
        <article class="dash-card dash-card--flush">
            <div class="dash-table-wrap">
                <table class="dash-table" id="membersTable" data-noun="members">
                    <thead><tr><th>No.</th><th>Name</th><th>Contact</th><th>Type</th><th>Status</th><th>{{ $yearLabel }}</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                        @foreach($members as $m)
                        @php $sub = $m->is_life ? 'Life' : ($m->sub_status ?: 'Not raised'); @endphp
                        <tr>
                            <td class="muted">{{ $m->member_no }}</td>
                            <td><strong>{{ $m->name }}</strong>@if($m->household)<small class="d-block text-muted text-truncate" style="max-width:260px" title="{{ $m->household }}">{{ $m->household }}</small>@endif</td>
                            <td><span class="d-block">{{ $m->email ?: '—' }}</span><small class="text-muted">{{ $m->mobile }}</small></td>
                            <td>{{ $m->type_name ?? '—' }}</td>
                            <td><span class="dash-badge dash-badge--{{ $m->status === 'Active' ? 'green' : 'slate' }}">{{ $m->status }}</span></td>
                            <td data-search="{{ $sub }}"><span class="dash-badge dash-badge--{{ $m->is_life ? 'violet' : $subBadge($m->sub_status) }}">{{ $sub }}</span>@if($m->sub_id && $m->amount_paid > 0 && $m->sub_status !== 'Paid')<small class="d-block text-muted">{{ $money($m->amount_paid, 2) }} of {{ $money($m->amount_due, 2) }}</small>@endif</td>
                            <td class="text-end text-nowrap">
                                @if(!$m->is_life && $m->status === 'Active')
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#payModal" data-pay="{{ json_encode(['id' => $m->id, 'name' => $m->name, 'due' => (float) ($m->amount_due ?? $m->annual_fee), 'paid' => (float) ($m->amount_paid ?? 0)]) }}">Record payment</button>
                                @endif
                                <div class="dropdown d-inline-block">
                                    <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="dropdown" aria-label="More"><i class="bi bi-three-dots"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#memberModal" data-member="{{ json_encode($m) }}"><i class="bi bi-pencil me-2"></i>Edit</a></li>
                                        <li><form method="post" action="{{ route('admin.members.destroy', $m->id) }}" onsubmit="return confirm('Delete {{ addslashes($m->name) }} and their subscription history? To keep the record, set their status to Resigned instead.')">@csrf @method('DELETE')<button class="dropdown-item text-danger"><i class="bi bi-trash me-2"></i>Delete</button></form></li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </article>
    </div>

    <div class="adm-pane" data-pane="subs">
        <section class="dash-grid">
            <article class="dash-card dash-span-3 dash-card--flush">
                <div class="dash-table-wrap">
                    <table class="dash-table" id="subsTable" data-noun="subscriptions">
                        <thead><tr><th>Member</th><th>Type</th><th class="num">Due</th><th class="num">Paid</th><th>Status</th><th>Paid on</th><th>Method</th><th>Reference</th></tr></thead>
                        <tbody>
                            @foreach($billable as $m)
                            <tr>
                                <td><strong>{{ $m->name }}</strong><small class="d-block text-muted">{{ $m->member_no }}</small></td>
                                <td>{{ $m->type_name }}</td>
                                <td class="num">{{ $money($m->amount_due ?? $m->annual_fee, 2) }}</td>
                                <td class="num">{{ $m->amount_paid ? $money($m->amount_paid, 2) : '—' }}</td>
                                <td><span class="dash-badge dash-badge--{{ $subBadge($m->sub_status) }}">{{ $m->sub_status ?: 'Not raised' }}</span></td>
                                <td class="muted">{{ $m->paid_on ? \Carbon\Carbon::parse($m->paid_on)->format('j M Y') : '—' }}</td>
                                <td class="muted">{{ $m->payment_method ? \App\Services\PaymentMethods::label($m->payment_method) : '—' }}</td>
                                <td class="muted">{{ $m->reference ?: '—' }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </article>
            <article class="dash-card">
                <header class="dash-card__head"><h2><i class="bi bi-bar-chart"></i> Last five years</h2></header>
                <ul class="dash-bars">
                    @foreach($history as $i => $h)
                    <li>
                        <span class="dash-bars__label">{{ $h['label'] }}</span>
                        <span class="dash-bars__track"><span class="dash-bars__fill c0" style="width:{{ round(100 * $h['paid'] / $histMax) }}%"></span></span>
                        <span class="dash-bars__val">{{ $money($h['paid']) }}<small>{{ $h['members'] }} paid</small></span>
                    </li>
                    @endforeach
                </ul>
            </article>
        </section>
    </div>

    <div class="adm-pane" data-pane="types">
        <article class="dash-card dash-card--flush">
            <div class="dash-table-wrap">
                <table class="dash-table">
                    <thead><tr><th>Type</th><th class="num">Yearly fee</th><th>Pays</th><th class="num">Active members</th><th></th></tr></thead>
                    <tbody>
                        @foreach($types as $t)
                        <tr>
                            <td><strong>{{ $t->name }}</strong></td>
                            <td class="num">{{ $money($t->annual_fee, 2) }}</td>
                            <td>{{ $t->is_life ? 'Once (life membership)' : 'Every year' }}</td>
                            <td class="num">{{ $active->where('member_type_id', $t->id)->count() }}</td>
                            <td class="text-end"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#typeModal" data-type="{{ json_encode($t) }}">Edit</button></td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </article>
        <div><button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#typeModal" data-type="{}"><i class="bi bi-plus-lg me-1"></i>Add type</button></div>
    </div>
</div>

{{-- Member --}}
<div class="modal fade" id="memberModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" method="post" data-store="{{ route('admin.members.store') }}" data-update="{{ route('admin.members.update', '__ID__') }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title" data-title>Add member</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-8"><label class="form-label">Full name</label><input name="name" class="form-control" required maxlength="255"></div>
                    <div class="col-md-4"><label class="form-label">Member no. <span class="text-muted">(auto if blank)</span></label><input name="member_no" class="form-control" maxlength="20"></div>
                    <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control"></div>
                    <div class="col-md-6"><label class="form-label">Mobile</label><input name="mobile" class="form-control" maxlength="30"></div>
                    <div class="col-md-6"><label class="form-label">Address</label><input name="address" class="form-control" maxlength="255"></div>
                    <div class="col-md-3"><label class="form-label">Suburb</label><input name="suburb" class="form-control" maxlength="80"></div>
                    <div class="col-md-3"><label class="form-label">Postcode</label><input name="postcode" class="form-control" maxlength="10"></div>
                    <div class="col-md-4"><label class="form-label">Membership type</label><select name="member_type_id" class="form-select" required>@foreach($types as $t)<option value="{{ $t->id }}">{{ $t->name }} ({{ $money($t->annual_fee) }}{{ $t->is_life ? ' once' : '/yr' }})</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">Status</label><select name="status" class="form-select">@foreach(\App\Http\Controllers\TempleMemberController::STATUSES as $s)<option>{{ $s }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">Member since</label><input type="date" name="joined_on" class="form-control"></div>
                    <div class="col-md-8"><label class="form-label">Household <span class="text-muted">(family members covered)</span></label><input name="household" class="form-control" maxlength="1000"></div>
                    <div class="col-md-4"><label class="form-label">Devotee account <span class="text-muted">(optional)</span></label>
                        <select name="devotee_id" class="form-select"><option value="">Not linked</option>@foreach($devotees as $d)<option value="{{ $d->devotee_id }}">{{ $d->name }}</option>@endforeach</select>
                    </div>
                    <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="2" maxlength="2000"></textarea></div>
                    <div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="email_opt_in" value="1" checked> <span class="form-check-label">Include in the Temple members email group</span></label></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save member</button></div>
        </form>
    </div>
</div>

{{-- Payment --}}
<div class="modal fade" id="payModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" data-action="{{ route('admin.members.payment', '__ID__') }}">
            @csrf
            <input type="hidden" name="year" value="{{ $year }}">
            <div class="modal-header"><h5 class="modal-title" data-title>Record payment</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body vstack gap-3">
                <p class="mb-0 text-muted small" data-summary></p>
                <div class="row g-2">
                    <div class="col"><label class="form-label">Amount received</label><input type="number" step="0.01" min="0" name="amount" class="form-control"></div>
                    <div class="col"><label class="form-label">Date</label><input type="date" name="paid_on" class="form-control" value="{{ now()->toDateString() }}"></div>
                </div>
                <div class="row g-2">
                    <div class="col"><label class="form-label">Method</label><select name="payment_method" class="form-select">@foreach($methods as $pm)<option value="{{ $pm }}">{{ \App\Services\PaymentMethods::label($pm) }}</option>@endforeach</select></div>
                    <div class="col"><label class="form-label">Reference <span class="text-muted">(optional)</span></label><input name="reference" class="form-control" maxlength="80"></div>
                </div>
                <label class="form-check"><input class="form-check-input" type="checkbox" name="waive" value="1"> <span class="form-check-label">Waive this year's fee instead</span></label>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
        </form>
    </div>
</div>

{{-- Membership type --}}
<div class="modal fade" id="typeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" data-store="{{ route('admin.members.types.store') }}" data-update="{{ route('admin.members.types.update', '__ID__') }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title" data-title>Membership type</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body vstack gap-3">
                <div><label class="form-label">Name</label><input name="name" class="form-control" required maxlength="60"></div>
                <div class="row g-2">
                    <div class="col"><label class="form-label">Fee</label><input type="number" step="0.01" min="0" name="annual_fee" class="form-control" required></div>
                    <div class="col"><label class="form-label">Order</label><input type="number" name="sort_order" class="form-control" min="0"></div>
                </div>
                <label class="form-check"><input class="form-check-input" type="checkbox" name="is_life" value="1"> <span class="form-check-label">Life membership (paid once, no yearly subscription)</span></label>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save type</button></div>
        </form>
    </div>
</div>
@endsection

@section('page-js')
<script>
(function () {
    const fmt = v => '$' + Number(v || 0).toFixed(2);
    document.querySelectorAll('.adm-tabs [data-view]').forEach(b => b.addEventListener('click', function () {
        document.querySelectorAll('.adm-tabs [data-view]').forEach(x => x.classList.toggle('is-active', x === b));
        document.querySelectorAll('.adm-pane').forEach(p => p.classList.toggle('is-active', p.dataset.pane === b.dataset.view));
        if (window.jQuery && $.fn.dataTable) $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
    }));
    function wire(id, attr, fill) {
        const modal = document.getElementById(id);
        modal.addEventListener('show.bs.modal', function (e) {
            const d = JSON.parse(e.relatedTarget?.getAttribute(attr) || '{}');
            const form = modal.querySelector('form');
            form.reset();
            if (form.dataset.store) form.action = d.id ? form.dataset.update.replace('__ID__', d.id) : form.dataset.store;
            fill(form, d);
        });
    }
    wire('memberModal', 'data-member', function (f, m) {
        f.querySelector('[data-title]').textContent = m.id ? 'Edit ' + m.name : 'Add member';
        ['member_no', 'name', 'email', 'mobile', 'address', 'suburb', 'postcode', 'member_type_id', 'status', 'joined_on', 'household', 'devotee_id', 'notes']
            .forEach(k => { if (m.id) f.elements[k].value = m[k] ?? ''; });
        f.elements.email_opt_in.checked = m.id ? !!m.email_opt_in : true;
    });
    wire('payModal', 'data-pay', function (f, p) {
        f.action = f.dataset.action.replace('__ID__', p.id);
        f.querySelector('[data-title]').textContent = 'Subscription payment — ' + p.name;
        f.querySelector('[data-summary]').textContent = 'Due ' + fmt(p.due) + (p.paid ? ', already paid ' + fmt(p.paid) : '') + '.';
        f.elements.amount.value = Math.max(0, p.due - p.paid).toFixed(2);
        f.elements.paid_on.value = new Date().toISOString().slice(0, 10);
    });
    wire('typeModal', 'data-type', function (f, t) {
        f.querySelector('[data-title]').textContent = t.id ? 'Edit ' + t.name : 'Add membership type';
        ['name', 'annual_fee', 'sort_order'].forEach(k => f.elements[k].value = t[k] ?? '');
        f.elements.is_life.checked = !!t.is_life;
    });
})();
$(function () {
    const opts = { pageLength: 25, order: [], autoWidth: false, language: { search: '', searchPlaceholder: 'Search name, number, email…' } };
    const t = $('#membersTable').DataTable(Object.assign({}, opts, { columnDefs: [{ orderable: false, targets: -1 }] }));
    $('#subsTable').DataTable(opts);
    $('#memberFilters select').on('change', function () {
        const v = this.value;
        t.column(this.dataset.col).search(v ? '^' + $.fn.dataTable.util.escapeRegex(v) + '$' : '', true, false).draw();
        $(this).closest('.adm-filter').toggleClass('is-set', !!v);
    });
});
</script>
@endsection
