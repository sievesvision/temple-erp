{{-- TOP BAR — menu / rail toggle · breadcrumb + page title · page tools · notifications.
     The sidebar is the only menu: other pages are never repeated here. A page can replace
     the title with @section('page-heading') and put its own controls (the period picker,
     a primary action) on the right with @section('appbar-tools'). --}}
@php
    [$navGroup, $navItem] = \App\Services\AdminNav::current();
    $pageTitle = trim(str_replace('Admin ', '', $__env->yieldContent('title', 'Dashboard')));
    // Older pages say "Manage …" / "… Management"; the heading uses the sidebar's own name.
    $pageTitle = [
        'Salary Management' => 'Salaries', 'Role Management' => 'Roles', 'System Users' => 'Users',
        'Audit Logs' => 'Audit log', 'Kiosk Devices' => 'Kiosks', 'QR Links' => 'QR links', 'Bookings' => 'Pooja bookings',
    ][preg_replace('/^Manage\s+/', '', $pageTitle)] ?? preg_replace('/^Manage\s+/', '', $pageTitle);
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
            @if($navGroup && !$navGroup['single'])
            <nav class="adm-crumb" aria-label="Breadcrumb">
                <a href="{{ $navGroup['items'][0]['url'] }}">{{ $navGroup['label'] }}</a>
                <i class="bi bi-chevron-right"></i>
                <a href="{{ $navItem['url'] }}" aria-current="page">{{ $navItem['label'] }}</a>
            </nav>
            @endif
            <h1>@hasSection('page-heading')@yield('page-heading')@else{!! $pageTitle !!}@endif</h1>
        </div>
        <div class="adm-appbar__tools">
            @yield('appbar-tools')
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
