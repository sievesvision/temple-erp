{{-- SIDEBAR — rendered from App\Services\AdminNav (the one navigation definition).
     Collapsible groups (<details>), an icon-only rail on desktop (html.adm-rail, remembered
     per browser) and an off-canvas drawer on tablets/phones (html.adm-sb-open). --}}
@php
    $navRole = session('active_role', auth()->user()->role ?? null);
    $navGroups = \App\Services\AdminNav::groups($navRole);
    [$homeLabel, $homeUrl, $homeActive] = \App\Services\AdminNav::home($navRole);
    $adminLogoText = $temple['admin_logo_text'] ?? 'SSVK ERP';
    $navUser = auth()->user();
    $navParts = preg_split('/\s+/', trim((string) ($navUser->name ?? '')));
    $navInitials = mb_strtoupper(mb_substr($navParts[0] ?? '', 0, 1) . (count($navParts) > 1 ? mb_substr(end($navParts), 0, 1) : ''));
@endphp
<aside class="adm-sidebar" id="sidebar" aria-label="Main navigation">
    <a class="adm-school" href="{{ $homeUrl }}">
        <img src="{{ $temple['admin_logo_icon'] ?? asset('images/logo.gif') }}" alt="">
        <span class="adm-school__name">
            <strong>{{ $adminLogoText }}</strong>
            <span>{{ $temple['name'] ?? '' }}</span>
        </span>
    </a>

    <nav class="adm-sidenav">
        <div class="adm-sidenav__single">
            <a href="{{ $homeUrl }}" class="adm-sidenav__link {{ $homeActive ? 'active' : '' }}" title="{{ $homeLabel }}">
                <i class="bi bi-speedometer2"></i><span>{{ $homeLabel }}</span>
            </a>
        </div>

        @foreach($navGroups as $g)
        @if($g['single'])
        @php $i = $g['items'][0]; @endphp
        <div class="adm-sidenav__single">
            <a href="{{ $i['url'] }}" class="adm-sidenav__link {{ $i['active'] ? 'active' : '' }}" title="{{ $i['label'] }}" @if($i['active']) aria-current="page" @endif>
                <i class="bi {{ $g['icon'] }}"></i><span>{{ $g['label'] }}</span>
            </a>
        </div>
        @continue
        @endif
        <details class="adm-sidenav__group" data-nav-group="{{ $g['key'] }}" @if($g['active']) open @endif>
            <summary class="adm-sidenav__head {{ $g['active'] ? 'is-active' : '' }}" title="{{ $g['label'] }}">
                <i class="bi {{ $g['icon'] }}"></i><span>{{ $g['label'] }}</span><i class="bi bi-chevron-down adm-sidenav__caret"></i>
            </summary>
            <div class="adm-sidenav__items">
                @foreach($g['items'] as $i)
                <a href="{{ $i['url'] }}" class="adm-sidenav__link {{ $i['active'] ? 'active' : '' }}" @if($i['active']) aria-current="page" @endif>
                    <i class="bi {{ $i['icon'] }}"></i><span>{{ $i['label'] }}</span>
                </a>
                @endforeach
            </div>
        </details>
        @endforeach
    </nav>

    <div class="adm-sbuser dropup">
        <button class="adm-sbuser__btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="{{ $navUser->name ?? '' }}">
            <span class="avatar">{{ $navInitials ?: '?' }}</span>
            <span class="adm-sbuser__meta">
                <span class="adm-sbuser__name">{{ $navUser->name ?? '' }}</span>
                <span class="adm-sbuser__role">{{ $navRole }}</span>
            </span>
            <i class="bi bi-three-dots-vertical adm-sbuser__more"></i>
        </button>
        <ul class="dropdown-menu">
            <li><a class="dropdown-item" href="{{ route('admin.dashboard') }}?tab=profile"><i class="bi bi-person me-2"></i>My profile</a></li>
            <li><hr class="dropdown-divider"></li>
            @include('partials.switch-role-menu')
            <li><a class="dropdown-item text-danger" id="sidebarLogoutBtn" href="javascript:void(0)" data-bs-toggle="modal" data-bs-target="#logoutModal"><i class="bi bi-box-arrow-right me-2"></i>Log out</a></li>
        </ul>
    </div>
</aside>
<div class="adm-backdrop" data-sb-close></div>
