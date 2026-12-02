@extends('admin.layouts.app')

{{-- Communication › Email groups — data: EmailGroupController::index(). --}}

@section('title', 'Email groups')

@php
    $sourceIcon = ['committee' => 'bi-people-fill', 'members' => 'bi-person-vcard', 'devotees' => 'bi-people', 'subcommittee' => 'bi-diagram-2', 'custom' => 'bi-person-lines-fill'];
    $withAddress = $groups->whereNotNull('group_email')->count();
@endphp

@section('appbar-tools')
    <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#groupModal" data-group="{}"><i class="bi bi-plus-lg me-1"></i>New group</button>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#composeModal" data-compose="{}"><i class="bi bi-envelope-paper me-1"></i>Write email</button>
@endsection

@section('content')
<div class="dash">
    @include('admin.partials.flash')

    @unless($sendingAllowed)
    <section class="adm-banner">
        <div><strong><i class="bi bi-pause-circle me-1"></i>Emails are held</strong><small>The system is in Testing Mode with emails switched off, so messages are saved in the history but not sent. Change this in Settings › System.</small></div>
    </section>
    @endunless

    <section class="dash-kpis">
        <div class="dash-kpi"><span class="dash-kpi__icon tone-blue"><i class="bi bi-collection"></i></span><span class="dash-kpi__label">Groups</span><span class="dash-kpi__value">{{ $groups->count() }}</span><span class="dash-kpi__sub">{{ $groups->where('source', 'custom')->count() }} custom</span></div>
        <div class="dash-kpi"><span class="dash-kpi__icon tone-green"><i class="bi bi-envelope-at"></i></span><span class="dash-kpi__label">With a group address</span><span class="dash-kpi__value">{{ $withAddress }}</span><span class="dash-kpi__sub">Google Workspace groups</span></div>
        <div class="dash-kpi"><span class="dash-kpi__icon tone-violet"><i class="bi bi-send"></i></span><span class="dash-kpi__label">Sent this month</span><span class="dash-kpi__value">{{ $messages->where('created_at', '>=', now()->startOfMonth())->where('delivery', '!=', 'held')->count() }}</span><span class="dash-kpi__sub">Messages to groups</span></div>
        <div class="dash-kpi"><span class="dash-kpi__icon tone-amber"><i class="bi bi-shield-lock"></i></span><span class="dash-kpi__label">Privacy</span><span class="dash-kpi__value" style="font-size:15px">Addresses hidden</span><span class="dash-kpi__sub">Each person gets their own copy</span></div>
    </section>

    <nav class="adm-tabs" role="tablist">
        <button type="button" class="is-active" data-view="groups"><i class="bi bi-collection"></i>Groups</button>
        <button type="button" data-view="sent"><i class="bi bi-send"></i>Sent <span class="adm-tabs__count">{{ $messages->count() }}</span></button>
    </nav>

    <div class="adm-pane is-active" data-pane="groups">
        <article class="dash-card dash-card--flush">
            <div class="dash-table-wrap">
                <table class="dash-table">
                    <thead><tr><th>Group</th><th>Who's in it</th><th class="num">People</th><th>Group address</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                        @foreach($groups as $g)
                        <tr class="{{ $g->is_active ? '' : 'opacity-50' }}">
                            <td><strong><i class="bi {{ $sourceIcon[$g->source] ?? 'bi-people' }} me-2 text-primary"></i>{{ $g->name }}</strong>@if($g->description)<small class="d-block text-muted">{{ $g->description }}</small>@endif</td>
                            <td><span class="dash-badge dash-badge--{{ $g->source === 'custom' ? 'slate' : 'blue' }}">{{ $sources[$g->source] ?? $g->source }}</span>@if($g->source !== 'custom')<small class="d-block text-muted">Updates automatically</small>@endif</td>
                            <td class="num">{{ $g->people->count() }}</td>
                            <td>@if($g->group_email)<span class="text-success"><i class="bi bi-check-circle me-1"></i>{{ $g->group_email }}</span>@else<span class="muted">Not set — each person is emailed separately</span>@endif</td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#composeModal" data-compose="{{ json_encode(['id' => $g->id]) }}" @disabled($g->people->isEmpty() && !$g->group_email)>Email</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#groupModal"
                                    data-group="{{ json_encode(['id' => $g->id, 'name' => $g->name, 'description' => $g->description, 'group_email' => $g->group_email, 'source' => $g->source, 'people' => $g->source === 'custom' ? $g->people->map(fn ($p) => $p->name ? "{$p->name} <{$p->email}>" : $p->email)->implode("\n") : null, 'preview' => $g->people->take(30)->map(fn ($p) => $p->name ?: $p->email)->implode(', ') . ($g->people->count() > 30 ? '…' : '')]) }}">{{ $g->source === 'custom' ? 'Edit' : 'Settings' }}</button>
                                @if($g->source === 'custom')
                                <form method="post" action="{{ route('admin.email-groups.destroy', $g->id) }}" class="d-inline" onsubmit="return confirm('Delete the {{ addslashes($g->name) }} group?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </article>
        <p class="dash-card__hint mb-0"><i class="bi bi-info-circle me-1"></i>Once Google Workspace is set up, create one Workspace group per group here (e.g. committee@…, members@…) and enter its address under <em>Settings</em>. Messages then go once to that address and Workspace delivers them, and people can reply to the group.</p>
    </div>

    <div class="adm-pane" data-pane="sent">
        <article class="dash-card dash-card--flush">
            <div class="dash-table-wrap">
                <table class="dash-table">
                    <thead><tr><th>When</th><th>Group</th><th>Subject</th><th class="num">People</th><th>Delivery</th><th>By</th></tr></thead>
                    <tbody>
                        @forelse($messages as $m)
                        <tr>
                            <td class="text-nowrap">{{ \Carbon\Carbon::parse($m->created_at)->format('j M Y, g:i a') }}</td>
                            <td>{{ $m->group_name }}</td>
                            <td><strong>{{ $m->subject }}</strong><small class="d-block text-muted text-truncate" style="max-width:360px">{{ \Illuminate\Support\Str::limit($m->body, 120) }}</small></td>
                            <td class="num">{{ $m->recipients }}</td>
                            <td>
                                @if($m->delivery === 'held')<span class="dash-badge dash-badge--amber">Held (testing)</span>
                                @elseif($m->failed)<span class="dash-badge dash-badge--red">{{ $m->failed }} failed</span>
                                @else<span class="dash-badge dash-badge--green">{{ $m->delivery === 'group_address' ? 'Group address' : 'Individually' }}</span>@endif
                            </td>
                            <td class="muted">{{ $m->sender ?? '—' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="dash-empty">No messages sent yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </article>
    </div>
</div>

{{-- Compose --}}
<div class="modal fade" id="composeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" method="post" data-action="{{ route('admin.email-groups.send', '__ID__') }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Write an email</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body vstack gap-3">
                <div><label class="form-label">To</label>
                    <select class="form-select" data-group-select required>
                        @foreach($groups->where('is_active', true) as $g)
                            <option value="{{ $g->id }}" data-count="{{ $g->people->count() }}" data-address="{{ $g->group_email }}">{{ $g->name }} ({{ $g->people->count() }})</option>
                        @endforeach
                    </select>
                    <small class="text-muted d-block mt-1" data-how></small>
                </div>
                <div><label class="form-label">Subject</label><input name="subject" class="form-control" required maxlength="200"></div>
                <div><label class="form-label">Message</label><textarea name="body" class="form-control" rows="9" required maxlength="20000"></textarea></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary"><i class="bi bi-send me-1"></i>Send</button></div>
        </form>
    </div>
</div>

{{-- Group --}}
<div class="modal fade" id="groupModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" method="post" data-store="{{ route('admin.email-groups.store') }}" data-update="{{ route('admin.email-groups.update', '__ID__') }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title" data-title>New group</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body vstack gap-3">
                <div><label class="form-label">Name</label><input name="name" class="form-control" required maxlength="255"></div>
                <div><label class="form-label">Description</label><input name="description" class="form-control" maxlength="1000"></div>
                <div><label class="form-label">Group address <span class="text-muted">(Google Workspace group, optional)</span></label><input type="email" name="group_email" class="form-control" placeholder="e.g. volunteers@…"></div>
                <div data-custom><label class="form-label">People</label><textarea name="people" class="form-control" rows="7" placeholder="One per line: Name &lt;email&gt; or just the email"></textarea></div>
                <div data-builtin class="d-none"><label class="form-label">People <span class="text-muted">(kept up to date automatically)</span></label><p class="small text-muted mb-0" data-preview></p></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save group</button></div>
        </form>
    </div>
</div>
@endsection

@section('page-js')
<script>
(function () {
    document.querySelectorAll('.adm-tabs [data-view]').forEach(b => b.addEventListener('click', function () {
        document.querySelectorAll('.adm-tabs [data-view]').forEach(x => x.classList.toggle('is-active', x === b));
        document.querySelectorAll('.adm-pane').forEach(p => p.classList.toggle('is-active', p.dataset.pane === b.dataset.view));
    }));

    const compose = document.getElementById('composeModal');
    const form = compose.querySelector('form');
    const select = form.querySelector('[data-group-select]');
    const how = form.querySelector('[data-how]');
    const describe = function () {
        const o = select.selectedOptions[0];
        if (!o) return;
        form.action = form.dataset.action.replace('__ID__', o.value);
        how.textContent = o.dataset.address
            ? 'Sent once to ' + o.dataset.address + '; Google Workspace delivers it to the group.'
            : 'Each of the ' + o.dataset.count + ' people gets their own copy — no one sees anyone else\'s address.';
    };
    select.addEventListener('change', describe);
    compose.addEventListener('show.bs.modal', function (e) {
        const d = JSON.parse(e.relatedTarget?.getAttribute('data-compose') || '{}');
        if (d.id) select.value = d.id;
        describe();
    });
    @if($compose)
        select.value = '{{ $compose }}';
        bootstrap.Modal.getOrCreateInstance(compose).show();
        describe();
    @endif

    const gm = document.getElementById('groupModal');
    gm.addEventListener('show.bs.modal', function (e) {
        const g = JSON.parse(e.relatedTarget?.getAttribute('data-group') || '{}');
        const f = gm.querySelector('form');
        f.reset();
        f.action = g.id ? f.dataset.update.replace('__ID__', g.id) : f.dataset.store;
        f.querySelector('[data-title]').textContent = g.id ? g.name : 'New group';
        ['name', 'description', 'group_email', 'people'].forEach(k => f.elements[k].value = g[k] ?? '');
        const builtin = g.id && g.source !== 'custom';
        f.elements.name.readOnly = builtin;
        f.querySelector('[data-custom]').classList.toggle('d-none', builtin);
        f.querySelector('[data-builtin]').classList.toggle('d-none', !builtin);
        f.querySelector('[data-preview]').textContent = g.preview || 'No one yet.';
    });
})();
</script>
@endsection
