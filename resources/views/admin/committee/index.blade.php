@extends('admin.layouts.app')

{{-- Organisation › Committee — one roster per term. Data: CommitteeTermController::index().
     Views: Members (the selected term) · Positions · All terms (history). --}}

@section('title', 'Committee')

@php
    $initials = function ($name) {
        $p = preg_split('/\s+/', trim((string) $name));
        return mb_strtoupper(mb_substr($p[0] ?? '', 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : ''));
    };
    $ordinal = fn ($n) => $n . (in_array($n % 100, [11, 12, 13]) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th'));
    $active = $members->whereNull('left_on');
    $withAccess = $active->filter(fn ($m) => (json_decode((string) $m->granted_roles, true) ?: []) !== [] || $m->user_id);
    $officers = $positions->where('is_office_bearer', true);
@endphp

@section('appbar-tools')
    @if($terms->isNotEmpty())
    <form method="get" action="{{ route('admin.committee.index') }}" class="m-0">
        <label class="adm-period__select"><i class="bi bi-calendar3"></i>
            <select name="term" aria-label="Term" onchange="this.form.submit()">
                @foreach($terms as $t)
                    <option value="{{ $t->id }}" @selected($term && $term->id === $t->id)>{{ $t->name }}{{ $t->is_current ? ' (current)' : '' }}</option>
                @endforeach
            </select>
        </label>
    </form>
    @endif
    @if($canAdd)
        <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#termModal"><i class="bi bi-calendar-plus me-1"></i>New term</button>
        @if($term)
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#memberModal" data-member="{}"><i class="bi bi-person-plus me-1"></i>Add member</button>
        @endif
    @endif
@endsection

@section('content')
<div class="dash">
    @include('admin.partials.flash')
    @if(session('setup_links'))
        <div class="alert alert-info">
            <strong>Password links</strong> (Testing Mode shows them here instead of emailing):
            <ul class="mb-0 mt-1">@foreach(session('setup_links') as $l)<li>{{ $l['name'] }}: <a href="{{ $l['setup_url'] }}" target="_blank" rel="noopener">set password</a></li>@endforeach</ul>
        </div>
    @endif

    @if(!$term)
        <article class="dash-card"><p class="dash-empty"><i class="bi bi-people"></i> No committee terms yet. Create the first one with <strong>New term</strong>.</p></article>
    @else
    <section class="adm-banner {{ $term->is_current ? 'is-current' : '' }}">
        <div>
            <strong>{{ $term->name }} committee</strong>
            @if($term->is_current)<span class="dash-badge dash-badge--green ms-2">Current</span>@else<span class="dash-badge dash-badge--slate ms-2">{{ \Carbon\Carbon::parse($term->starts_on)->isFuture() ? 'Upcoming' : 'Past' }}</span>@endif
            <small>{{ \Carbon\Carbon::parse($term->starts_on)->format('j M Y') }} – {{ $term->ends_on ? \Carbon\Carbon::parse($term->ends_on)->format('j M Y') : 'open' }}@if($term->elected_on) · elected {{ \Carbon\Carbon::parse($term->elected_on)->format('j M Y') }}@endif</small>
            @if(!$term->is_current)<small>Only the current committee can sign in. Past terms are kept as the record of who served.</small>@endif
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if($canEdit && !$term->is_current)
            <form method="post" action="{{ route('admin.committee.terms.current', $term->id) }}" onsubmit="return confirm('Make {{ $term->name }} the current committee? Its members get sign-in access and the current committee\'s access is taken back.')">
                @csrf<button class="btn btn-primary btn-sm"><i class="bi bi-check2-circle me-1"></i>Make current</button>
            </form>
            @endif
            @if($canEdit)<button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#editTermModal"><i class="bi bi-pencil me-1"></i>Edit term</button>@endif
            @if($canDelete && !$term->is_current)
            <form method="post" action="{{ route('admin.committee.terms.destroy', $term->id) }}" onsubmit="return confirm('Delete the {{ $term->name }} term and its roster? This cannot be undone.')">
                @csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Delete</button>
            </form>
            @endif
        </div>
    </section>

    <section class="dash-kpis">
        <div class="dash-kpi"><span class="dash-kpi__icon tone-blue"><i class="bi bi-people"></i></span><span class="dash-kpi__label">Members</span><span class="dash-kpi__value">{{ $active->count() }}</span><span class="dash-kpi__sub">{{ $members->count() - $active->count() ? ($members->count() - $active->count()) . ' left during the term' : 'Serving this term' }}</span></div>
        <div class="dash-kpi"><span class="dash-kpi__icon tone-violet"><i class="bi bi-award"></i></span><span class="dash-kpi__label">Office bearers</span><span class="dash-kpi__value">{{ $officers->count() - $vacant->count() }}<small>/{{ $officers->count() }}</small></span><span class="dash-kpi__sub">{{ $vacant->isEmpty() ? 'Every office filled' : 'Vacant: ' . $vacant->pluck('title')->implode(', ') }}</span></div>
        <div class="dash-kpi"><span class="dash-kpi__icon tone-green"><i class="bi bi-key"></i></span><span class="dash-kpi__label">With sign-in</span><span class="dash-kpi__value">{{ $term->is_current ? $withAccess->count() : '—' }}</span><span class="dash-kpi__sub">{{ $term->is_current ? 'Members with an email get access' : 'Not the current term' }}</span></div>
        <div class="dash-kpi"><span class="dash-kpi__icon tone-amber"><i class="bi bi-arrow-repeat"></i></span><span class="dash-kpi__label">Returning</span><span class="dash-kpi__value">{{ $active->filter(fn ($m) => ($service[strtolower($m->email ?: $m->name)] ?? 1) > 1)->count() }}</span><span class="dash-kpi__sub">Also served in an earlier term</span></div>
    </section>
    @endif

    <nav class="adm-tabs" role="tablist">
        <button type="button" class="is-active" data-view="members"><i class="bi bi-people"></i>Members</button>
        <button type="button" data-view="positions"><i class="bi bi-diagram-3"></i>Positions <span class="adm-tabs__count">{{ $positions->count() }}</span></button>
        <button type="button" data-view="history"><i class="bi bi-clock-history"></i>All terms <span class="adm-tabs__count">{{ $terms->count() }}</span></button>
    </nav>

    <div class="adm-pane is-active" data-pane="members">
        @if($term && $members->isEmpty())
            <article class="dash-card"><p class="dash-empty"><i class="bi bi-person-plus"></i> No one on the {{ $term->name }} roster yet. Use <strong>Add member</strong>, or create the term again carrying forward last year's committee.</p></article>
        @endif
        <div class="adm-people">
            @foreach($members as $m)
            @php
                $roles = json_decode((string) $m->granted_roles, true) ?: [];
                $terms_served = $service[strtolower($m->email ?: $m->name)] ?? 1;
            @endphp
            <article class="adm-person {{ $m->left_on ? 'is-left' : '' }}">
                <div class="adm-person__photo">
                    @if($m->photo)<img src="{{ asset($m->photo) }}" alt="">@else<span>{{ $initials($m->name) }}</span>@endif
                </div>
                <div class="adm-person__body">
                    <span class="adm-person__role">{{ $m->position ?? 'No position' }}</span>
                    <strong class="adm-person__name">{{ $m->name }}</strong>
                    @if($m->role_email)<a class="adm-person__line" href="mailto:{{ $m->role_email }}"><i class="bi bi-envelope-at"></i>{{ $m->role_email }}</a>@endif
                    @if($m->email)<a class="adm-person__line" href="mailto:{{ $m->email }}"><i class="bi bi-envelope"></i>{{ $m->email }}</a>@endif
                    @if($m->mobile)<a class="adm-person__line" href="tel:{{ $m->mobile }}"><i class="bi bi-telephone"></i>{{ $m->mobile }}</a>@endif
                    <div class="adm-person__tags">
                        @if($m->left_on)<span class="dash-badge dash-badge--red">Left {{ \Carbon\Carbon::parse($m->left_on)->format('M Y') }}</span>@endif
                        @if($terms_served > 1)<span class="dash-badge dash-badge--blue">{{ $ordinal($terms_served) }} term</span>@endif
                        @if($term->is_current && !$m->left_on)
                            @if($roles || $m->user_id)
                                <span class="dash-badge dash-badge--green" title="Signs in as {{ implode(' / ', $roles ?: ['Committee']) }}"><i class="bi bi-key me-1"></i>{{ implode(' + ', $roles ?: ['Committee']) }}</span>
                                <small class="text-muted">{{ $m->last_login_at ? 'Last signed in ' . \Carbon\Carbon::parse($m->last_login_at)->diffForHumans() : 'Not signed in yet' }}</small>
                            @elseif(!$m->email)
                                <span class="dash-badge dash-badge--amber">No email — no sign-in</span>
                            @endif
                        @endif
                    </div>
                    @if($m->bio)<p class="adm-person__bio">{{ $m->bio }}</p>@endif
                </div>
                @if($canEdit || $canDelete)
                <div class="dropdown adm-person__menu">
                    <button class="adm-icon-btn" type="button" data-bs-toggle="dropdown" aria-label="Actions for {{ $m->name }}"><i class="bi bi-three-dots-vertical"></i></button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        @if($canEdit)<li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#memberModal" data-member="{{ json_encode($m) }}"><i class="bi bi-pencil me-2"></i>Edit</a></li>@endif
                        @if($canDelete)
                        <li>
                            <form method="post" action="{{ route('admin.committee.members.destroy', $m->id) }}" onsubmit="return confirm('Remove {{ addslashes($m->name) }} from the {{ $term->name }} roster? Their committee sign-in from this roster is taken back.')">
                                @csrf @method('DELETE')<button class="dropdown-item text-danger"><i class="bi bi-person-dash me-2"></i>Remove from term</button>
                            </form>
                        </li>
                        @endif
                    </ul>
                </div>
                @endif
            </article>
            @endforeach
        </div>
    </div>

    <div class="adm-pane" data-pane="positions">
        <article class="dash-card dash-card--flush">
            <div class="dash-table-wrap">
                <table class="dash-table">
                    <thead><tr><th>Position</th><th>Sign-in access</th><th>Role email</th><th>Office bearer</th><th class="num">Order</th>@if($canEdit)<th></th>@endif</tr></thead>
                    <tbody>
                        @foreach($positions as $p)
                        <tr>
                            <td><strong>{{ $p->title }}</strong></td>
                            <td>{{ $positionRoles[$p->access_role] ?? $p->access_role }}</td>
                            <td class="muted">{{ $p->role_email ?: '—' }}</td>
                            <td>{!! $p->is_office_bearer ? '<i class="bi bi-check2 text-success"></i>' : '<span class="muted">—</span>' !!}</td>
                            <td class="num muted">{{ $p->sort_order }}</td>
                            @if($canEdit)
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#positionModal" data-position="{{ json_encode($p) }}">Edit</button>
                                @if($canDelete)
                                <form method="post" action="{{ route('admin.committee.positions.destroy', $p->id) }}" class="d-inline" onsubmit="return confirm('Delete the {{ addslashes($p->title) }} position?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form>
                                @endif
                            </td>
                            @endif
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </article>
        @if($canAdd)<div><button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#positionModal" data-position="{}"><i class="bi bi-plus-lg me-1"></i>Add position</button></div>@endif
        <p class="dash-card__hint">A position's access is what its holder can do when signed in: every member gets the Committee role; a Treasurer can also get Accountant. The role email (e.g. president@…) belongs to the position and passes to whoever holds it next term.</p>
    </div>

    <div class="adm-pane" data-pane="history">
        <article class="dash-card dash-card--flush">
            <div class="dash-table-wrap">
                <table class="dash-table">
                    <thead><tr><th>Term</th><th>Dates</th><th>Elected</th><th class="num">Members</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach($terms as $t)
                        <tr>
                            <td><a href="{{ route('admin.committee.index', ['term' => $t->id]) }}"><strong>{{ $t->name }}</strong></a></td>
                            <td class="muted">{{ \Carbon\Carbon::parse($t->starts_on)->format('j M Y') }} – {{ $t->ends_on ? \Carbon\Carbon::parse($t->ends_on)->format('j M Y') : 'open' }}</td>
                            <td class="muted">{{ $t->elected_on ? \Carbon\Carbon::parse($t->elected_on)->format('j M Y') : '—' }}</td>
                            <td class="num">{{ DB::table('committee_term_members')->where('term_id', $t->id)->count() }}</td>
                            <td>@if($t->is_current)<span class="dash-badge dash-badge--green">Current</span>@else<span class="dash-badge dash-badge--slate">{{ \Carbon\Carbon::parse($t->starts_on)->isFuture() ? 'Upcoming' : 'Past' }}</span>@endif</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </article>
    </div>
</div>

{{-- New term --}}
<div class="modal fade" id="termModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="{{ route('admin.committee.terms.store') }}">
            @csrf
            @php
                $nextStart = $terms->max('starts_on') ? \Carbon\Carbon::parse($terms->max('starts_on'))->addYear() : now()->month(7)->day(1);
            @endphp
            <div class="modal-header"><h5 class="modal-title">New committee term</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body vstack gap-3">
                <div><label class="form-label">Name</label><input name="name" class="form-control" required maxlength="60" value="{{ $nextStart->year }}–{{ substr((string) ($nextStart->year + 1), 2) }}"></div>
                <div class="row g-2">
                    <div class="col"><label class="form-label">Starts</label><input type="date" name="starts_on" class="form-control" required value="{{ $nextStart->toDateString() }}"></div>
                    <div class="col"><label class="form-label">Ends</label><input type="date" name="ends_on" class="form-control" value="{{ $nextStart->copy()->addYear()->subDay()->toDateString() }}"></div>
                </div>
                <div><label class="form-label">Election / AGM date <span class="text-muted">(optional)</span></label><input type="date" name="elected_on" class="form-control"></div>
                <div>
                    <label class="form-label">Members</label>
                    <select name="copy_from" class="form-select">
                        <option value="">Start empty — add the newly elected members</option>
                        @foreach($terms as $t)
                            <option value="{{ $t->id }}" @selected($t->is_current)>Carry forward the {{ $t->name }} committee</option>
                        @endforeach
                    </select>
                </div>
                <label class="form-check"><input class="form-check-input" type="checkbox" name="make_current" value="1"> <span class="form-check-label">Make it the current committee now (moves sign-in access to its members)</span></label>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Create term</button></div>
        </form>
    </div>
</div>

@if($term)
{{-- Edit term --}}
<div class="modal fade" id="editTermModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="{{ route('admin.committee.terms.update', $term->id) }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Edit {{ $term->name }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body vstack gap-3">
                <div><label class="form-label">Name</label><input name="name" class="form-control" required maxlength="60" value="{{ $term->name }}"></div>
                <div class="row g-2">
                    <div class="col"><label class="form-label">Starts</label><input type="date" name="starts_on" class="form-control" required value="{{ $term->starts_on }}"></div>
                    <div class="col"><label class="form-label">Ends</label><input type="date" name="ends_on" class="form-control" value="{{ $term->ends_on }}"></div>
                </div>
                <div><label class="form-label">Election / AGM date</label><input type="date" name="elected_on" class="form-control" value="{{ $term->elected_on }}"></div>
                <div><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="3">{{ $term->notes }}</textarea></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
        </form>
    </div>
</div>

{{-- Add / edit member --}}
<div class="modal fade" id="memberModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" method="post" enctype="multipart/form-data" data-store="{{ route('admin.committee.members.store', $term->id) }}" data-update="{{ route('admin.committee.members.update', '__ID__') }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title" data-title>Add member to {{ $term->name }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Position</label>
                        <select name="position_id" class="form-select" required>
                            @foreach($positions as $p)<option value="{{ $p->id }}">{{ $p->title }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-6" data-pick-wrap>
                        <label class="form-label">Temple member <span class="text-muted">(fills the details)</span></label>
                        <select name="temple_member_id" class="form-select" data-pick-member>
                            <option value="">Not linked</option>
                            @foreach($templeMembers as $tm)<option value="{{ $tm->id }}" data-name="{{ $tm->name }}" data-email="{{ $tm->email }}" data-mobile="{{ $tm->mobile }}">{{ $tm->name }} · {{ $tm->member_no }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-6"><label class="form-label">Full name</label><input name="name" class="form-control" required maxlength="255"></div>
                    <div class="col-md-6"><label class="form-label">Email <span class="text-muted">(needed for sign-in)</span></label><input type="email" name="email" class="form-control"></div>
                    <div class="col-md-6"><label class="form-label">Mobile</label><input name="mobile" class="form-control" maxlength="30"></div>
                    <div class="col-md-6"><label class="form-label">Photo</label><input type="file" name="photo" class="form-control" accept="image/*">
                        <label class="form-check mt-1 d-none" data-remove-photo><input class="form-check-input" type="checkbox" name="remove_photo" value="1"> <span class="form-check-label small">Remove current photo</span></label>
                    </div>
                    <div class="col-md-6"><label class="form-label">Joined the committee</label><input type="date" name="joined_on" class="form-control"></div>
                    <div class="col-md-6"><label class="form-label">Left during the term <span class="text-muted">(resigned)</span></label><input type="date" name="left_on" class="form-control"></div>
                    <div class="col-12"><label class="form-label">About <span class="text-muted">(optional)</span></label><textarea name="bio" class="form-control" rows="2" maxlength="2000"></textarea></div>
                </div>
                @if($term->is_current)<p class="small text-muted mt-3 mb-0"><i class="bi bi-key me-1"></i>Saving gives them a sign-in as Committee (and their position's role). New people are emailed a link to set a password.</p>@endif
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save member</button></div>
        </form>
    </div>
</div>
@endif

{{-- Add / edit position --}}
<div class="modal fade" id="positionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" data-store="{{ route('admin.committee.positions.store') }}" data-update="{{ route('admin.committee.positions.update', '__ID__') }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title" data-title>Position</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body vstack gap-3">
                <div><label class="form-label">Title</label><input name="title" class="form-control" required maxlength="100"></div>
                <div><label class="form-label">Sign-in access</label>
                    <select name="access_role" class="form-select">@foreach($positionRoles as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                </div>
                <div><label class="form-label">Role email <span class="text-muted">(optional, e.g. treasurer@…)</span></label><input type="email" name="role_email" class="form-control"></div>
                <div class="row g-2 align-items-end">
                    <div class="col"><label class="form-label">Order</label><input type="number" name="sort_order" class="form-control" min="0" max="9999"></div>
                    <div class="col"><label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="is_office_bearer" value="1"> <span class="form-check-label">Office bearer</span></label></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save position</button></div>
        </form>
    </div>
</div>
@endsection

@section('page-js')
<script>
(function () {
    // Views
    document.querySelectorAll('.adm-tabs [data-view]').forEach(b => b.addEventListener('click', function () {
        document.querySelectorAll('.adm-tabs [data-view]').forEach(x => x.classList.toggle('is-active', x === b));
        document.querySelectorAll('.adm-pane').forEach(p => p.classList.toggle('is-active', p.dataset.pane === b.dataset.view));
    }));

    // One modal for add + edit: fills from the clicked item's JSON.
    function wire(modalId, attr, fill) {
        const modal = document.getElementById(modalId);
        if (!modal) return;
        modal.addEventListener('show.bs.modal', function (e) {
            const data = JSON.parse(e.relatedTarget?.getAttribute(attr) || '{}');
            const form = modal.querySelector('form');
            form.reset();
            form.action = data.id ? form.dataset.update.replace('__ID__', data.id) : form.dataset.store;
            fill(form, data);
        });
    }
    wire('memberModal', 'data-member', function (form, m) {
        form.querySelector('[data-title]').textContent = m.id ? 'Edit ' + m.name : form.querySelector('[data-title]').textContent.replace(/^Edit .*/, 'Add member');
        ['position_id', 'name', 'email', 'mobile', 'bio', 'joined_on', 'left_on', 'temple_member_id'].forEach(k => { if (form.elements[k]) form.elements[k].value = m[k] ?? ''; });
        form.querySelector('[data-remove-photo]').classList.toggle('d-none', !m.photo);
    });
    wire('positionModal', 'data-position', function (form, p) {
        form.querySelector('[data-title]').textContent = p.id ? 'Edit ' + p.title : 'Add position';
        ['title', 'access_role', 'role_email', 'sort_order'].forEach(k => { form.elements[k].value = p[k] ?? (k === 'access_role' ? 'Committee' : ''); });
        form.elements['is_office_bearer'].checked = !!p.is_office_bearer;
    });

    // Picking a temple member fills the person's details.
    const pick = document.querySelector('[data-pick-member]');
    if (pick) pick.addEventListener('change', function () {
        const o = pick.selectedOptions[0];
        if (!o || !o.value) return;
        const f = pick.form;
        f.elements.name.value = o.dataset.name || '';
        f.elements.email.value = o.dataset.email || '';
        f.elements.mobile.value = o.dataset.mobile || '';
    });
})();
</script>
@endsection
