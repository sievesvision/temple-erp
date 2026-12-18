@extends('admin.layouts.app')

{{-- Finance › Xero — the configuration the integration needs, ready before connecting is
     switched on. Nothing on this page calls Xero. Data: XeroController::index(). --}}

@section('title', 'Xero')

@php
    $connected = $connection && $connection->status === 'connected';
    $groupNames = ['income' => 'Income accounts', 'clearing' => 'Clearing and bank accounts', 'other' => 'Refunds and fees'];
    $total = $mappings->count();
@endphp

@section('content')
<div class="dash">
    @include('admin.partials.flash')

    <section class="adm-banner">
        <div><strong><i class="bi bi-info-circle me-1"></i>Set up, not yet connected</strong><small>Everything Xero needs is configured here. Connecting and sending will be switched on in a later release, so no data leaves this system yet. This system stays the record of every transaction; Xero gets accounting summaries.</small></div>
    </section>

    <section class="dash-kpis">
        <div class="dash-kpi">
            <span class="dash-kpi__icon tone-{{ $connected ? 'green' : 'slate' }}"><i class="bi bi-plug"></i></span>
            <span class="dash-kpi__label">Connection</span>
            <span class="dash-kpi__value" style="font-size:17px">{{ $connected ? $connection->tenant_name : 'Not connected' }}</span>
            <span class="dash-kpi__sub">{{ $clientId !== '' && $hasSecret ? 'App details saved' : 'App details needed' }}</span>
        </div>
        <div class="dash-kpi">
            <span class="dash-kpi__icon tone-blue"><i class="bi bi-diagram-3"></i></span>
            <span class="dash-kpi__label">Accounts mapped</span>
            <span class="dash-kpi__value">{{ $mapped }}<small> / {{ $total }}</small></span>
            <span class="dash-kpi__sub">{{ $approvedBy ? 'Approved by ' . $approvedBy : 'Not approved yet' }}</span>
        </div>
        <div class="dash-kpi">
            <span class="dash-kpi__icon tone-violet"><i class="bi bi-arrow-repeat"></i></span>
            <span class="dash-kpi__label">Sync</span>
            <span class="dash-kpi__value" style="font-size:17px">{{ $sync['enabled'] === '1' ? ($sync['mode'] === 'scheduled' ? 'Daily at ' . $sync['schedule_time'] : 'Manual') : 'Off' }}</span>
            <span class="dash-kpi__sub">{{ $sync['summary_level'] === 'daily_method' ? 'Daily totals per payment method' : 'Daily totals per category and method' }}</span>
        </div>
        <div class="dash-kpi">
            <span class="dash-kpi__icon tone-amber"><i class="bi bi-clock-history"></i></span>
            <span class="dash-kpi__label">Last sync</span>
            <span class="dash-kpi__value {{ $connection?->last_sync_at ? '' : 'dash-kpi__value--empty' }}" style="font-size:17px">{{ $connection?->last_sync_at ? \Carbon\Carbon::parse($connection->last_sync_at)->format('j M Y, g:i a') : '—' }}</span>
            <span class="dash-kpi__sub">{{ $batches->count() }} sync {{ $batches->count() === 1 ? 'batch' : 'batches' }}</span>
        </div>
    </section>

    <nav class="adm-tabs" role="tablist" aria-label="Xero">
        @foreach(['connection' => ['bi-plug', 'Connection'], 'mapping' => ['bi-diagram-3', 'Account mapping'], 'sync' => ['bi-sliders', 'Sync settings'], 'history' => ['bi-clock-history', 'History']] as $key => [$icon, $label])
            <button type="button" data-view="{{ $key }}" class="{{ $tab === $key ? 'is-active' : '' }}"><i class="bi {{ $icon }}"></i>{{ $label }}</button>
        @endforeach
    </nav>

    {{-- ═════════════ Connection ═════════════ --}}
    <div class="adm-pane {{ $tab === 'connection' ? 'is-active' : '' }}" data-pane="connection">
        <section class="dash-grid">
            <article class="dash-card dash-span-2">
                <header class="dash-card__head"><h2><i class="bi bi-key"></i> The temple's Xero app</h2></header>
                <p class="dash-card__hint">The temple registers its own app at developer.xero.com (Web app, OAuth 2.0), so the connection belongs to the temple. Use the redirect URI below, then paste the app's client ID and secret here.</p>
                <form method="post" action="{{ route('admin.xero.connection') }}" class="d-flex flex-column gap-3">
                    @csrf
                    <div>
                        <label class="form-label" for="xRedirect">Redirect URI (copy into the Xero app)</label>
                        <div class="input-group">
                            <input id="xRedirect" class="form-control" value="{{ $redirectUri }}" readonly>
                            <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('xRedirect').value); this.textContent='Copied'">Copy</button>
                        </div>
                    </div>
                    <div>
                        <label class="form-label" for="xClient">Client ID</label>
                        <input id="xClient" name="client_id" class="form-control" value="{{ old('client_id', $clientId) }}" autocomplete="off">
                    </div>
                    <div>
                        <label class="form-label" for="xSecret">Client secret</label>
                        <input id="xSecret" name="client_secret" type="password" class="form-control" autocomplete="new-password" placeholder="{{ $hasSecret ? 'Saved — leave blank to keep it' : 'Paste the secret' }}">
                        @if($hasSecret)
                        <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="clear_secret" value="1" id="xClear"><label class="form-check-label small" for="xClear">Remove the saved secret</label></div>
                        @endif
                        <small class="text-muted">Stored encrypted. It's never shown again.</small>
                    </div>
                    <div><button class="btn btn-primary">Save app details</button></div>
                </form>
            </article>
            <article class="dash-card dash-span-2">
                <header class="dash-card__head"><h2><i class="bi bi-plug"></i> Connection</h2></header>
                @if($connected)
                    <ul class="dash-legend">
                        <li><span class="dash-legend__name">Organisation</span><span class="dash-legend__val">{{ $connection->tenant_name }}</span></li>
                        <li><span class="dash-legend__name">Connected</span><span class="dash-legend__val">{{ \Carbon\Carbon::parse($connection->connected_at)->format('j M Y') }}</span></li>
                    </ul>
                @else
                    <p class="dash-empty mb-3"><i class="bi bi-plug"></i> Not connected.</p>
                @endif
                <p class="dash-card__hint">Access asked for when connecting: <code>accounting.transactions</code>, <code>accounting.settings.read</code> (to list accounts and tax rates), <code>offline_access</code>. Donor names and contact details are not sent.</p>
                <div><button type="button" class="btn btn-outline-secondary" disabled title="Switched on in a later release"><i class="bi bi-box-arrow-up-right me-1"></i>Connect to Xero</button></div>
            </article>
        </section>
    </div>

    {{-- ═════════════ Account mapping ═════════════ --}}
    <div class="adm-pane {{ $tab === 'mapping' ? 'is-active' : '' }}" data-pane="mapping">
        <form method="post" action="{{ route('admin.xero.mappings') }}" class="d-flex flex-column gap-3">
            @csrf
            <div class="adm-toolbar">
                <span class="dash-card__hint">Once connected, accounts and tax rates are picked from the temple's Xero organisation. Until then they can be typed in from its chart of accounts. Any change needs approving again.</span>
                <span class="adm-toolbar__spacer"></span>
                <button class="btn btn-primary btn-sm">Save mapping</button>
            </div>
            @foreach($mappings->groupBy('group') as $group => $rows)
            <article class="dash-card dash-card--flush">
                <header class="dash-card__head px-3 pt-3"><h2>{{ $groupNames[$group] ?? $group }}</h2></header>
                <div class="dash-table-wrap">
                    <table class="dash-table">
                        <thead><tr><th>In this system</th><th style="width:120px">Account code</th><th>Account name</th><th style="width:150px">Tax type</th><th>Tracking category</th><th>Tracking option</th></tr></thead>
                        <tbody>
                            @foreach($rows as $m)
                            <tr>
                                <td><strong>{{ $m->label }}</strong></td>
                                <td><input class="form-control form-control-sm" name="map[{{ $m->id }}][account_code]" value="{{ $m->account_code }}" aria-label="{{ $m->label }} account code"></td>
                                <td><input class="form-control form-control-sm" name="map[{{ $m->id }}][account_name]" value="{{ $m->account_name }}" aria-label="{{ $m->label }} account name"></td>
                                <td><input class="form-control form-control-sm" name="map[{{ $m->id }}][tax_type]" value="{{ $m->tax_type }}" placeholder="{{ $group === 'income' ? 'e.g. GST-free income' : '' }}" aria-label="{{ $m->label }} tax type"></td>
                                <td><input class="form-control form-control-sm" name="map[{{ $m->id }}][tracking_category]" value="{{ $m->tracking_category }}" aria-label="{{ $m->label }} tracking category"></td>
                                <td><input class="form-control form-control-sm" name="map[{{ $m->id }}][tracking_option]" value="{{ $m->tracking_option }}" aria-label="{{ $m->label }} tracking option"></td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </article>
            @endforeach
        </form>
        <article class="dash-card">
            <header class="dash-card__head"><h2><i class="bi bi-patch-check"></i> Approval</h2></header>
            @if($approvedBy)
                <p class="mb-0"><span class="dash-badge dash-badge--green">Approved</span> by {{ $approvedBy }} on {{ \Carbon\Carbon::parse($approvedAt)->format('j M Y, g:i a') }}.</p>
            @else
                <p class="dash-card__hint">The treasurer checks the mapping before anything is sent. Every income and clearing account must be mapped.</p>
                <form method="post" action="{{ route('admin.xero.mappings.approve') }}">@csrf<button class="btn btn-outline-primary">Approve mapping</button></form>
            @endif
        </article>
    </div>

    {{-- ═════════════ Sync settings ═════════════ --}}
    <div class="adm-pane {{ $tab === 'sync' ? 'is-active' : '' }}" data-pane="sync">
        <article class="dash-card">
            <form method="post" action="{{ route('admin.xero.sync') }}" class="row g-3">
                @csrf
                <div class="col-12">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="enabled" value="1" id="xEnabled" @checked($sync['enabled'] === '1')><label class="form-check-label fw-semibold" for="xEnabled">Sync to Xero</label></div>
                    <small class="text-muted">Has no effect until connecting is switched on.</small>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="xMode">When</label>
                    <select id="xMode" name="mode" class="form-select">
                        <option value="manual" @selected($sync['mode'] === 'manual')>Manually (Sync now)</option>
                        <option value="scheduled" @selected($sync['mode'] === 'scheduled')>Every day, automatically</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="xTime">At</label>
                    <input id="xTime" type="time" name="schedule_time" class="form-control" value="{{ $sync['schedule_time'] }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="xStart">Send from</label>
                    <input id="xStart" type="date" name="start_date" class="form-control" value="{{ $sync['start_date'] }}">
                    <small class="text-muted">Nothing earlier is sent.</small>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="xLevel">What is sent</label>
                    <select id="xLevel" name="summary_level" class="form-select">
                        <option value="daily_method_category" @selected($sync['summary_level'] === 'daily_method_category')>One total per day, per category and payment method</option>
                        <option value="daily_method" @selected($sync['summary_level'] === 'daily_method')>One total per day, per payment method</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="xType">Recorded in Xero as</label>
                    <select id="xType" name="record_type" class="form-select">
                        <option value="bank_transaction" @selected($sync['record_type'] === 'bank_transaction')>Receive money (into each clearing account)</option>
                        <option value="manual_journal" @selected($sync['record_type'] === 'manual_journal')>Manual journal</option>
                    </select>
                </div>
                <div class="col-12">
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="donations_individual" value="1" id="xIndiv" @checked($sync['donations_individual'] === '1')><label class="form-check-label" for="xIndiv">Send each donation as its own record (instead of in the daily total)</label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="require_approval" value="1" id="xApprove" @checked($sync['require_approval'] === '1')><label class="form-check-label" for="xApprove">Show a preview and wait for approval before sending</label></div>
                </div>
                <div class="col-12"><button class="btn btn-primary">Save sync settings</button></div>
            </form>
        </article>
    </div>

    {{-- ═════════════ History ═════════════ --}}
    <div class="adm-pane {{ $tab === 'history' ? 'is-active' : '' }}" data-pane="history">
        <article class="dash-card dash-card--flush">
            <div class="dash-table-wrap">
                <table class="dash-table">
                    <thead><tr><th>Period</th><th>Kind</th><th class="num">Lines</th><th class="num">Gross</th><th class="num">Refunds</th><th class="num">Net</th><th>Status</th><th>Sent</th></tr></thead>
                    <tbody>
                        @forelse($batches as $b)
                        <tr>
                            <td>{{ \Carbon\Carbon::parse($b->period_from)->format('j M Y') }} – {{ \Carbon\Carbon::parse($b->period_to)->format('j M Y') }}</td>
                            <td>{{ $b->kind === 'daily_summary' ? 'Daily summary' : 'Transactions' }}</td>
                            <td class="num">{{ number_format($b->line_count) }}</td>
                            <td class="num">{{ \App\Services\AdminDashboard::money((float) $b->gross, 2) }}</td>
                            <td class="num">{{ \App\Services\AdminDashboard::money((float) $b->refunds, 2) }}</td>
                            <td class="num"><strong>{{ \App\Services\AdminDashboard::money((float) $b->net, 2) }}</strong></td>
                            <td><span class="dash-badge dash-badge--{{ ['sent' => 'green', 'failed' => 'red', 'partial' => 'amber'][$b->status] ?? 'slate' }}">{{ ucfirst($b->status) }}</span></td>
                            <td class="muted">{{ $b->sent_at ? \Carbon\Carbon::parse($b->sent_at)->format('j M, g:i a') : '—' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="8" class="dash-empty"><i class="bi bi-inbox"></i> Nothing has been sent to Xero.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </article>
    </div>
</div>
@endsection

@section('page-js')
<script>
document.querySelectorAll('.adm-tabs [data-view]').forEach(b => b.addEventListener('click', function () {
    document.querySelectorAll('.adm-tabs [data-view]').forEach(x => x.classList.toggle('is-active', x === b));
    document.querySelectorAll('.adm-pane').forEach(p => p.classList.toggle('is-active', p.dataset.pane === b.dataset.view));
    const url = new URL(location.href); url.searchParams.set('tab', b.dataset.view); history.replaceState(null, '', url);
}));
</script>
@endsection
