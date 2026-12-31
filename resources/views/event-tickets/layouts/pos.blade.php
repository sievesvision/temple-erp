{{-- The ticket POS: one screen for everything to do with an event's tickets. Same top bar,
     side menu, footer and theme as the event's donation counter. Sections fill
     @section('content'); set $posActive (menu entry) and $posView (body data-pos-view). --}}
@php
    $evKey = $event->slug ?? $event->event_id;
    $posTheme = in_array($event->pos_theme, \App\Models\Event::POS_THEMES, true) ? $event->pos_theme : 'maroon';
    $posUser = auth()->user();
    $initials = collect(preg_split('/\s+/', trim($posUser->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $posCan = $posCan ?? \App\Services\EventTicketPosNav::can($event, $posUser);
    $railItems = \App\Services\EventTicketPosNav::items($event, $posCan);
    $posActive = $posActive ?? 'entry';
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Tickets') · {{ $event->event_name }} · SievesPOS v{{ config('sievespos.version') }}</title>
    <link rel="icon" type="image/gif" href="{{ $temple['logo'] ?? '' }}">
    <link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @include('admin.partials.event-pos-styles')
    @include('event-tickets.partials.pos-manage-styles')
    @stack('styles')
</head>
<body class="pos-theme-{{ $posTheme }} tk-pos" data-pos-view="{{ $posView ?? 'manage' }}" @if(!empty($posLocalViews)) data-pos-local-views="1" @endif>
    @include('partials.test-banner')
    <nav class="pos-nav" aria-label="Ticket POS">
        <div class="pos-brand">
            <img src="{{ $temple['admin_logo_icon'] ?? $temple['logo'] ?? '' }}" alt="" class="pos-brand-logo">
            <div class="pos-brand-text">
                <h1>{{ $event->event_name }}</h1>
                <span class="pos-brand-sub">{{ $temple['name'] ?? 'Temple' }} · Tickets</span>
            </div>
        </div>
        <span class="pos-nav-rule" aria-hidden="true"></span>
        <div class="pos-nav-tools">
            <div class="dropdown">
                <button class="pos-nav-tool pos-user-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Account">
                    <span class="pos-avatar" aria-hidden="true">{{ $initials }}</span>
                    <span class="pos-user-text">
                        <span class="pos-user-name">{{ $posUser->name }}</span>
                        @if($posUser->role)<span class="pos-user-role">{{ $posUser->role }}</span>@endif
                    </span>
                    <i class="bi bi-chevron-down pos-user-caret" aria-hidden="true"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><h6 class="dropdown-header">{{ $posUser->name }}</h6></li>
                    <li id="posAppSettingsItem" hidden><a class="dropdown-item" href="#" id="posAppSettingsLink"><i class="bi bi-tablet"></i>App settings</a></li>
                    <li><a class="dropdown-item" href="#" onclick="event.preventDefault(); window.location.reload();"><i class="bi bi-arrow-clockwise"></i>Reload page</a></li>
                    @if($posCan['donation_pos'])
                    <li><a class="dropdown-item" href="{{ route('admin.events.pos', $event->event_id) }}"><i class="bi bi-heart"></i>Donation counter</a></li>
                    @endif
                    @if($posCan['portal'])
                    <li><a class="dropdown-item" href="{{ route('admin.events.portal', $evKey) }}"><i class="bi bi-speedometer2"></i>Event portal</a></li>
                    @endif
                    @if($posCan['pos_pin'])
                    <li><a class="dropdown-item" href="{{ route('pos.pin.edit') }}"><i class="bi bi-grid-3x3-gap-fill"></i>Manage POS PIN</a></li>
                    @endif
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="{{ route('logout', ['from' => 'pos']) }}"><i class="bi bi-box-arrow-right"></i>Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="pos-shell">
    <nav class="pos-rail" aria-label="Ticket POS menu">
        <div class="pos-rail-logo" aria-hidden="true"><img src="{{ $temple['admin_logo_icon'] ?? $temple['logo'] ?? '' }}" alt=""></div>
        @foreach($railItems as $item)
            @if(!empty($item['divider']))<div class="pos-rail-sep" aria-hidden="true"></div>@endif
            <a class="pos-rail-btn {{ $item['key'] === $posActive ? 'active' : '' }}" href="{{ $item['url'] }}" @if($item['view']) data-view="{{ $item['view'] }}" @endif title="{{ $item['label'] }}" @if($item['key'] === $posActive) aria-current="page" @endif><i class="bi {{ $item['icon'] }}"></i><span>{{ $item['label'] }}</span></a>
        @endforeach
        <div class="pos-rail-tools">
            @if($posCan['donation_pos'])
            <a class="pos-rail-btn" href="{{ route('admin.events.pos', $event->event_id) }}" title="Donation counter"><i class="bi bi-heart"></i><span>Donation</span></a>
            @endif
            @if($event->slug)
            <a class="pos-rail-btn" href="{{ route('event-tickets.show', $event->slug) }}" target="_blank" rel="noopener" title="Public ticket page"><i class="bi bi-box-arrow-up-right"></i><span>Public page</span></a>
            @endif
            <button type="button" class="pos-rail-collapse" id="posRailToggle" aria-pressed="false" title="Collapse sidebar"><i class="bi bi-chevron-double-left"></i><span>Collapse</span></button>
        </div>
    </nav>

    <div class="pos-main">
        @yield('content')
    </div>
    </div>

    <footer class="pos-footer-bar">
        <div class="pos-footer">
            <div class="pos-footer-powered">
                <div class="pos-footer-powered-top">
                    <span class="version">Powered by</span>
                    <img src="{{ asset('images/SievesPos_simple_logo.png') }}" alt="SievesPOS">
                    <strong>v{{ config('sievespos.version') }}</strong>
                </div>
                <div class="pos-footer-powered-sub">sievesvision.com</div>
            </div>
            <div class="pos-footer-right"><div class="pos-footer-date" id="posFooterDate"></div><div class="pos-footer-time" id="posFooterTime"></div></div>
        </div>
    </footer>

<div class="tk-toast" id="toast"></div>
<script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<script>
    if (window.matchMedia && window.matchMedia('(pointer: coarse)').matches) { document.body.classList.add('pos-touch'); }
    (function () {
        var item = document.getElementById('posAppSettingsItem'), link = document.getElementById('posAppSettingsLink');
        if (item && link && window.SsvkNative && typeof window.SsvkNative.openSettings === 'function') {
            item.hidden = false;
            link.addEventListener('click', function (e) { e.preventDefault(); window.SsvkNative.openSettings(); });
        }
    })();
    (function () {
        var KEY = 'posRailCollapsed', btn = document.getElementById('posRailToggle');
        function apply(on) { document.body.classList.toggle('pos-rail-collapsed', on); btn.setAttribute('aria-pressed', on ? 'true' : 'false'); btn.title = on ? 'Expand sidebar' : 'Collapse sidebar'; }
        var saved = false; try { saved = localStorage.getItem(KEY) === '1'; } catch (e) {}
        apply(saved);
        btn.addEventListener('click', function () { var on = !document.body.classList.contains('pos-rail-collapsed'); apply(on); try { localStorage.setItem(KEY, on ? '1' : '0'); } catch (e) {} });
    })();
    (function clock() {
        var d = new Date(), de = document.getElementById('posFooterDate'), te = document.getElementById('posFooterTime');
        if (de) { de.textContent = d.toLocaleDateString('en-AU', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }).replace(/,(?= \d{4})/, ''); }
        if (te) { te.textContent = d.toLocaleTimeString('en-AU', { hour: '2-digit', minute: '2-digit', hour12: false }); }
        setTimeout(clock, 15000);
    })();
    window.tkToast = (function () {
        var el = document.getElementById('toast'), timer;
        return function (msg, err) { el.textContent = msg; el.className = 'tk-toast' + (err ? ' err' : ''); el.style.display = 'block'; clearTimeout(timer); timer = setTimeout(function () { el.style.display = 'none'; }, 3200); };
    })();
    // Screens that hold several views (the counter: Sell, Recent, Check-in) switch them
    // without reloading; everywhere else the menu entries are ordinary links.
    (function () {
        if (document.body.dataset.posLocalViews !== '1') { return; }
        var btns = document.querySelectorAll('.pos-rail-btn[data-view]');
        window.tkShowView = function (view, push) {
            document.body.dataset.posView = view;
            btns.forEach(function (b) { var on = b.dataset.view === view; b.classList.toggle('active', on); if (on) { b.setAttribute('aria-current', 'page'); } else { b.removeAttribute('aria-current'); } });
            if (push !== false && window.history && history.replaceState) { history.replaceState(null, '', view === 'entry' ? location.pathname : location.pathname + '?view=' + view); }
            document.dispatchEvent(new CustomEvent('tk:view', { detail: view }));
        };
        btns.forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); window.tkShowView(b.dataset.view); }); });
    })();
</script>
@stack('scripts')
</body>
</html>
