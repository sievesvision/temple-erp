@extends('admin.layouts.app')

{{-- Organisation › Sub-committees — data: SubcommitteeController::index(). --}}

@section('title', 'Sub-committees')

@section('appbar-tools')
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#subModal"><i class="bi bi-plus-lg me-1"></i>New sub-committee</button>
@endsection

@section('content')
<div class="dash">
    @include('admin.partials.flash')

    <section class="dash-kpis">
        <div class="dash-kpi"><span class="dash-kpi__icon tone-blue"><i class="bi bi-diagram-2"></i></span><span class="dash-kpi__label">Active</span><span class="dash-kpi__value">{{ $counts['Active'] ?? 0 }}</span><span class="dash-kpi__sub">{{ $counts['Closed'] ?? 0 }} closed</span></div>
        <div class="dash-kpi"><span class="dash-kpi__icon tone-violet"><i class="bi bi-list-check"></i></span><span class="dash-kpi__label">Open tasks</span><span class="dash-kpi__value">{{ $openTasks }}</span><span class="dash-kpi__sub">Across active sub-committees</span></div>
        <div class="dash-kpi"><span class="dash-kpi__icon tone-red"><i class="bi bi-alarm"></i></span><span class="dash-kpi__label">Overdue</span><span class="dash-kpi__value {{ $overdueTasks ? '' : 'dash-kpi__value--empty' }}">{{ $overdueTasks }}</span><span class="dash-kpi__sub">Past their due date</span></div>
        <div class="dash-kpi"><span class="dash-kpi__icon tone-amber"><i class="bi bi-calendar-week"></i></span><span class="dash-kpi__label">Due in 14 days</span><span class="dash-kpi__value">{{ $dueSoon->where('due_on', '>=', now()->toDateString())->count() }}</span><span class="dash-kpi__sub">Still open</span></div>
    </section>

    <nav class="adm-tabs">
        @foreach(['Active' => 'Active', 'Closed' => 'Closed', 'all' => 'All'] as $k => $v)
            <a href="{{ route('admin.subcommittees.index', ['status' => $k]) }}" class="{{ $status === $k ? 'is-active' : '' }}">{{ $v }}</a>
        @endforeach
    </nav>

    <section class="dash-grid">
        <div class="dash-span-3">
            @if($subs->isEmpty())
                <article class="dash-card"><p class="dash-empty"><i class="bi bi-diagram-2"></i> No {{ $status === 'all' ? '' : strtolower($status) }} sub-committees. Create one for a festival, the kitchen, the building fund…</p></article>
            @endif
            <div class="adm-cards">
                @foreach($subs as $s)
                @php $total = $s->open + $s->done; @endphp
                <a class="adm-card-link" href="{{ route('admin.subcommittees.show', $s->id) }}">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <h3>{{ $s->name }}</h3>
                        <span class="dash-badge dash-badge--{{ $s->status === 'Active' ? 'green' : 'slate' }}">{{ $s->status }}</span>
                    </div>
                    @if($s->purpose)<p>{{ \Illuminate\Support\Str::limit($s->purpose, 120) }}</p>@endif
                    <div class="adm-card-link__meta">
                        <span><i class="bi bi-person-badge"></i>{{ $s->lead->name ?? 'No lead yet' }}</span>
                        <span><i class="bi bi-people"></i>{{ $s->people }} {{ $s->people === 1 ? 'person' : 'people' }}</span>
                        <span><i class="bi bi-list-check"></i>{{ $s->open }} open</span>
                        @if($s->overdue)<span class="text-danger fw-bold"><i class="bi bi-alarm text-danger"></i>{{ $s->overdue }} overdue</span>@endif
                    </div>
                    @if($total)
                        <span class="dash-progress" title="{{ $s->done }} of {{ $total }} tasks done"><span style="width:{{ round(100 * $s->done / $total) }}%"></span></span>
                    @endif
                </a>
                @endforeach
            </div>
        </div>
        <article class="dash-card">
            <header class="dash-card__head"><h2><i class="bi bi-calendar-week"></i> Coming up</h2></header>
            @forelse($dueSoon as $t)
                <div class="adm-task mb-2">
                    <strong>{{ $t->title }}</strong>
                    <div class="adm-task__meta">
                        <span>{{ $t->sub_name }}</span>
                        <span class="{{ $t->due_on < now()->toDateString() ? 'overdue' : '' }}"><i class="bi bi-calendar"></i> {{ \Carbon\Carbon::parse($t->due_on)->format('j M') }}</span>
                        @if($t->assignee)<span><i class="bi bi-person"></i> {{ $t->assignee }}</span>@endif
                    </div>
                </div>
            @empty
                <p class="dash-empty">Nothing due in the next two weeks.</p>
            @endforelse
        </article>
    </section>
</div>

<div class="modal fade" id="subModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="{{ route('admin.subcommittees.store') }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title">New sub-committee</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body vstack gap-3">
                <div><label class="form-label">Name</label><input name="name" class="form-control" required maxlength="255" placeholder="e.g. Thai Pongal festival"></div>
                <div><label class="form-label">Purpose</label><textarea name="purpose" class="form-control" rows="3" maxlength="2000" placeholder="What this group is responsible for"></textarea></div>
                <div class="row g-2">
                    <div class="col"><label class="form-label">From</label><input type="date" name="starts_on" class="form-control"></div>
                    <div class="col"><label class="form-label">Until</label><input type="date" name="ends_on" class="form-control"></div>
                </div>
                <div><label class="form-label">Group email <span class="text-muted">(optional — its Google Workspace group)</span></label><input type="email" name="group_email" class="form-control" placeholder="pongal@…"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Create</button></div>
        </form>
    </div>
</div>
@endsection
