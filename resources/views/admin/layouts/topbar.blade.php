{{-- TOP BAR — menu / rail toggle · breadcrumb + page title · notifications, then the
     current section's pages as sub-tabs (all from App\Services\AdminNav). A page can
     replace the title with @section('page-heading') or hide the sub-tabs with
     @section('subnav', ''). --}}
@php
    [$navGroup, $navItem] = \App\Services\AdminNav::current();
    $pageTitle = trim(str_replace('Admin ', '', $__env->yieldContent('title', 'Dashboard')));
    $subItems = $navGroup ? array_values(array_filter($navGroup['items'], fn ($i) => !$i['deep'])) : [];
    $showSubnav = count($subItems) > 1 && !$__env->hasSection('subnav');
    $user = Auth::user();
    $notifications = DB::table('notifications')->where('user_id', $user->id)->where('is_read', false)->orderBy('created_at', 'desc')->get();
    $totalNotifCount = $notifications->count();
@endphp
@include('partials.test-banner')
<header class="adm-appbar">
    <div class="adm-appbar__row">
        <button class="adm-icon-btn" id="menuToggle" type="button" aria-label="Show or hide the menu" title="Show or hide the menu">
            <i class="bi bi-layout-sidebar"></i>
        </button>
        <div class="adm-appbar__title">
            @if($navGroup)
            <nav class="adm-crumb" aria-label="Breadcrumb">
                <a href="{{ $navGroup['items'][0]['url'] }}">{{ $navGroup['label'] }}</a>
                <i class="bi bi-chevron-right"></i>
                <a href="{{ $navItem['url'] }}" aria-current="page">{{ $navItem['label'] }}</a>
            </nav>
            @endif
            <h1>@hasSection('page-heading')@yield('page-heading')@else{!! $pageTitle !!}@endif</h1>
        </div>
        <div class="adm-appbar__tools">
            <div class="dropdown">
                <button class="adm-icon-btn position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
                    <i class="bi bi-bell"></i>
                    @if($totalNotifCount > 0)
                    <span class="adm-notif-count">{{ $totalNotifCount }}</span>
                    @endif
                </button>
                <ul class="dropdown-menu dropdown-menu-end adm-notif-menu">
                    <li class="adm-notif-menu__head">
                        <span>Notifications</span>
                        @if($totalNotifCount > 0)
                        <button class="btn btn-link btn-sm p-0" id="markAllReadBtn" type="button">Mark all as read</button>
                        @endif
                    </li>
                    @forelse($notifications as $notif)
                    <li>
                        <div class="dropdown-item text-wrap">
                            <div class="fw-semibold">{{ $notif->message }}</div>
                            <div class="text-muted small">{{ date('d M Y h:i A', strtotime($notif->created_at)) }}</div>
                        </div>
                    </li>
                    @empty
                    <li class="adm-notif-menu__empty"><i class="bi bi-bell-slash"></i> No new notifications</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
    @if($showSubnav)
    <nav class="adm-subtabs" aria-label="{{ $navGroup['label'] }}">
        @foreach($subItems as $i)
        <a href="{{ $i['url'] }}" class="{{ $i['active'] ? 'is-active' : '' }}" @if($i['active']) aria-current="page" @endif><i class="bi {{ $i['icon'] }}"></i>{{ $i['label'] }}</a>
        @endforeach
    </nav>
    @endif
</header>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const markReadBtn = document.getElementById('markAllReadBtn');
    if (markReadBtn) {
        markReadBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            fetch('{{ route('admin.notifications.mark-read') }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
            }).then(res => res.json()).then(data => { if (data.success) window.location.reload(); }).catch(err => console.error(err));
        });
    }
});
</script>
