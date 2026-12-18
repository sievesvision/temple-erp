@extends('admin.layouts.app')

{{-- One sub-committee: its tasks (board) and people. Data: SubcommitteeController::show(). --}}

@section('title', $sub->name)

@php
    $statuses = \App\Http\Controllers\SubcommitteeController::TASK_STATUSES;
    $byStatus = $tasks->groupBy('status');
    $today = now()->toDateString();
    $prioBadge = ['High' => 'red', 'Normal' => 'slate', 'Low' => 'blue'];
    $sourceLabel = ['committee' => 'Committee', 'member' => 'Temple member', 'devotee' => 'Devotee', 'other' => 'Other'];
    $lead = $people->firstWhere('is_lead', true);
@endphp

@section('appbar-tools')
    <a href="{{ route('admin.subcommittees.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>All sub-committees</a>
    @if($group)
        <a href="{{ route('admin.email-groups.index', ['compose' => $group->id]) }}" class="btn btn-outline-secondary"><i class="bi bi-envelope me-1"></i>Email the group</a>
    @endif
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#taskModal" data-task="{}"><i class="bi bi-plus-lg me-1"></i>Add task</button>
@endsection

@section('content')
<div class="dash">
    @include('admin.partials.flash')

    <section class="adm-banner {{ $sub->status === 'Active' ? 'is-current' : '' }}">
        <div>
            <strong>{{ $sub->name }}</strong> <span class="dash-badge dash-badge--{{ $sub->status === 'Active' ? 'green' : 'slate' }} ms-1">{{ $sub->status }}</span>
            @if($sub->purpose)<small>{{ $sub->purpose }}</small>@endif
            <small>
                <i class="bi bi-person-badge"></i> Lead: {{ $lead->name ?? 'not chosen yet' }}
                @if($sub->starts_on || $sub->ends_on) · {{ $sub->starts_on ? \Carbon\Carbon::parse($sub->starts_on)->format('j M Y') : '…' }} – {{ $sub->ends_on ? \Carbon\Carbon::parse($sub->ends_on)->format('j M Y') : '…' }}@endif
                @if($sub->group_email) · <i class="bi bi-envelope-at"></i> {{ $sub->group_email }}@endif
            </small>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#editSubModal"><i class="bi bi-pencil me-1"></i>Edit</button>
            <form method="post" action="{{ route('admin.subcommittees.destroy', $sub->id) }}" onsubmit="return confirm('Delete {{ addslashes($sub->name) }} with its people and tasks? To keep the record, close it instead.')">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Delete</button></form>
        </div>
    </section>

    <nav class="adm-tabs" role="tablist">
        <button type="button" class="is-active" data-view="tasks"><i class="bi bi-kanban"></i>Tasks <span class="adm-tabs__count">{{ $tasks->where('status', '!=', 'Done')->count() }} open</span></button>
        <button type="button" data-view="people"><i class="bi bi-people"></i>People <span class="adm-tabs__count">{{ $people->count() }}</span></button>
    </nav>

    <div class="adm-pane is-active" data-pane="tasks">
        <div class="adm-board">
            @foreach($statuses as $st)
            <section class="adm-board__col">
                <div class="adm-board__head"><span>{{ $st }}</span><span class="adm-tabs__count">{{ ($byStatus[$st] ?? collect())->count() }}</span></div>
                @forelse($byStatus[$st] ?? [] as $t)
                <div class="adm-task">
                    <div class="d-flex justify-content-between gap-2">
                        <strong>{{ $t->title }}</strong>
                        @if($t->priority !== 'Normal')<span class="dash-badge dash-badge--{{ $prioBadge[$t->priority] }}">{{ $t->priority }}</span>@endif
                    </div>
                    @if($t->details)<p>{{ \Illuminate\Support\Str::limit($t->details, 160) }}</p>@endif
                    <div class="adm-task__meta">
                        <span><i class="bi bi-person"></i> {{ $t->assignee ?? 'Unassigned' }}</span>
                        @if($t->due_on)<span class="{{ $st !== 'Done' && $t->due_on < $today ? 'overdue' : '' }}"><i class="bi bi-calendar"></i> {{ \Carbon\Carbon::parse($t->due_on)->format('j M Y') }}</span>@endif
                    </div>
                    <div class="adm-task__actions">
                        @foreach($statuses as $to)
                            @continue($to === $st)
                            <form method="post" action="{{ route('admin.subcommittees.tasks.status', [$sub->id, $t->id]) }}">@csrf<input type="hidden" name="status" value="{{ $to }}"><button class="btn btn-sm btn-outline-secondary">{{ $to === 'Done' ? 'Mark done' : ($to === 'In progress' ? 'Start' : 'Back to do') }}</button></form>
                        @endforeach
                        <button type="button" class="btn btn-sm btn-link px-1" data-bs-toggle="modal" data-bs-target="#taskModal" data-task="{{ json_encode($t) }}">Edit</button>
                    </div>
                </div>
                @empty
                <p class="dash-empty small mb-0">Nothing here.</p>
                @endforelse
            </section>
            @endforeach
        </div>
    </div>

    <div class="adm-pane" data-pane="people">
        <section class="dash-grid">
            <article class="dash-card dash-card--flush dash-span-3">
                <div class="dash-table-wrap">
                    <table class="dash-table">
                        <thead><tr><th>Name</th><th>Role</th><th>From</th><th>Contact</th><th class="num">Open tasks</th><th></th></tr></thead>
                        <tbody>
                            @forelse($people as $p)
                            <tr>
                                <td><strong>{{ $p->name }}</strong></td>
                                <td>@if($p->is_lead)<span class="dash-badge dash-badge--blue">Lead</span>@endif {{ $p->role_note }}</td>
                                <td class="muted">{{ $sourceLabel[$p->source] ?? $p->source }}</td>
                                <td><span class="d-block">{{ $p->email ?: '—' }}</span><small class="text-muted">{{ $p->mobile }}</small></td>
                                <td class="num">{{ $tasks->where('assignee_id', $p->id)->where('status', '!=', 'Done')->count() }}</td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#personModal" data-person="{{ json_encode($p) }}">Edit</button>
                                    <form method="post" action="{{ route('admin.subcommittees.people.destroy', [$sub->id, $p->id]) }}" class="d-inline" onsubmit="return confirm('Remove {{ addslashes($p->name) }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Remove</button></form>
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="6" class="dash-empty">No one yet. Add the lead first.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </article>
            <article class="dash-card">
                <header class="dash-card__head"><h2><i class="bi bi-person-plus"></i> Add someone</h2></header>
                <form method="post" action="{{ route('admin.subcommittees.people.store', $sub->id) }}" class="vstack gap-2" id="addPerson">
                    @csrf
                    <select name="source" class="form-select" data-source>
                        <option value="committee">From the committee</option>
                        <option value="member">From temple members</option>
                        <option value="devotee">From devotees</option>
                        <option value="other">Someone else</option>
                    </select>
                    @foreach($sources as $key => $list)
                    <select name="source_id" class="form-select" data-list="{{ $key }}" @if($key !== 'committee') hidden disabled @endif>
                        <option value="">Choose…</option>
                        @foreach($list as $x)<option value="{{ $x->id }}">{{ $x->name }}{{ !empty($x->note) ? ' · ' . $x->note : '' }}</option>@endforeach
                    </select>
                    @endforeach
                    <div data-other hidden class="vstack gap-2">
                        <input name="name" class="form-control" placeholder="Full name" maxlength="255" disabled>
                        <input type="email" name="email" class="form-control" placeholder="Email" disabled>
                        <input name="mobile" class="form-control" placeholder="Mobile" maxlength="30" disabled>
                    </div>
                    <input name="role_note" class="form-control" placeholder="Role in the group (optional)" maxlength="80">
                    <label class="form-check"><input class="form-check-input" type="checkbox" name="is_lead" value="1" @checked(!$lead)> <span class="form-check-label">Team lead</span></label>
                    <button class="btn btn-primary">Add</button>
                </form>
            </article>
        </section>
    </div>
</div>

{{-- Task --}}
<div class="modal fade" id="taskModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" data-store="{{ route('admin.subcommittees.tasks.store', $sub->id) }}" data-update="{{ route('admin.subcommittees.tasks.update', [$sub->id, '__ID__']) }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title" data-title>Add task</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body vstack gap-3">
                <div><label class="form-label">Task</label><input name="title" class="form-control" required maxlength="255"></div>
                <div><label class="form-label">Details</label><textarea name="details" class="form-control" rows="3" maxlength="4000"></textarea></div>
                <div class="row g-2">
                    <div class="col-7"><label class="form-label">Owner</label><select name="assignee_id" class="form-select"><option value="">Unassigned</option>@foreach($people as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
                    <div class="col-5"><label class="form-label">Due</label><input type="date" name="due_on" class="form-control"></div>
                </div>
                <div class="row g-2">
                    <div class="col"><label class="form-label">Status</label><select name="status" class="form-select">@foreach($statuses as $s)<option>{{ $s }}</option>@endforeach</select></div>
                    <div class="col"><label class="form-label">Priority</label><select name="priority" class="form-select">@foreach(\App\Http\Controllers\SubcommitteeController::PRIORITIES as $p)<option @selected($p === 'Normal')>{{ $p }}</option>@endforeach</select></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-danger me-auto d-none" data-delete>Delete</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save task</button>
            </div>
        </form>
        <form method="post" id="deleteTask" data-action="{{ route('admin.subcommittees.tasks.destroy', [$sub->id, '__ID__']) }}">@csrf @method('DELETE')</form>
    </div>
</div>

{{-- Person --}}
<div class="modal fade" id="personModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" data-update="{{ route('admin.subcommittees.people.update', [$sub->id, '__ID__']) }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title" data-title>Edit</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body vstack gap-3">
                <div><label class="form-label">Name</label><input name="name" class="form-control" required maxlength="255"></div>
                <div class="row g-2"><div class="col"><label class="form-label">Email</label><input type="email" name="email" class="form-control"></div><div class="col"><label class="form-label">Mobile</label><input name="mobile" class="form-control" maxlength="30"></div></div>
                <div><label class="form-label">Role in the group</label><input name="role_note" class="form-control" maxlength="80"></div>
                <label class="form-check"><input class="form-check-input" type="checkbox" name="is_lead" value="1"> <span class="form-check-label">Team lead</span></label>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
        </form>
    </div>
</div>

{{-- Edit sub-committee --}}
<div class="modal fade" id="editSubModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="{{ route('admin.subcommittees.update', $sub->id) }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Edit {{ $sub->name }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body vstack gap-3">
                <div><label class="form-label">Name</label><input name="name" class="form-control" required maxlength="255" value="{{ $sub->name }}"></div>
                <div><label class="form-label">Purpose</label><textarea name="purpose" class="form-control" rows="3" maxlength="2000">{{ $sub->purpose }}</textarea></div>
                <div class="row g-2">
                    <div class="col"><label class="form-label">From</label><input type="date" name="starts_on" class="form-control" value="{{ $sub->starts_on }}"></div>
                    <div class="col"><label class="form-label">Until</label><input type="date" name="ends_on" class="form-control" value="{{ $sub->ends_on }}"></div>
                </div>
                <div><label class="form-label">Group email</label><input type="email" name="group_email" class="form-control" value="{{ $sub->group_email }}"></div>
                <div><label class="form-label">Status</label><select name="status" class="form-select"><option @selected($sub->status === 'Active')>Active</option><option @selected($sub->status === 'Closed')>Closed</option></select></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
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

    // Add someone: show the list for the chosen source, or the free-text fields.
    const form = document.getElementById('addPerson');
    const source = form.querySelector('[data-source]');
    const other = form.querySelector('[data-other]');
    source.addEventListener('change', function () {
        form.querySelectorAll('[data-list]').forEach(s => { const on = s.dataset.list === source.value; s.hidden = !on; s.disabled = !on; });
        other.hidden = source.value !== 'other';
        other.querySelectorAll('input').forEach(i => i.disabled = source.value !== 'other');
    });

    const taskModal = document.getElementById('taskModal');
    taskModal.addEventListener('show.bs.modal', function (e) {
        const t = JSON.parse(e.relatedTarget?.getAttribute('data-task') || '{}');
        const f = taskModal.querySelector('form.modal-content');
        f.reset();
        f.action = t.id ? f.dataset.update.replace('__ID__', t.id) : f.dataset.store;
        f.querySelector('[data-title]').textContent = t.id ? 'Edit task' : 'Add task';
        ['title', 'details', 'assignee_id', 'due_on', 'status', 'priority'].forEach(k => { if (t.id) f.elements[k].value = t[k] ?? ''; });
        const del = f.querySelector('[data-delete]');
        del.classList.toggle('d-none', !t.id);
        del.onclick = function () {
            if (!confirm('Delete this task?')) return;
            const d = document.getElementById('deleteTask');
            d.action = d.dataset.action.replace('__ID__', t.id);
            d.submit();
        };
    });

    const personModal = document.getElementById('personModal');
    personModal.addEventListener('show.bs.modal', function (e) {
        const p = JSON.parse(e.relatedTarget.getAttribute('data-person'));
        const f = personModal.querySelector('form');
        f.action = f.dataset.update.replace('__ID__', p.id);
        f.querySelector('[data-title]').textContent = 'Edit ' + p.name;
        ['name', 'email', 'mobile', 'role_note'].forEach(k => f.elements[k].value = p[k] ?? '');
        f.elements.is_lead.checked = !!p.is_lead;
    });
})();
</script>
@endsection
