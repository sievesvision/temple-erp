<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title','Temple ERP')</title>
    <link rel="icon" type="image/gif" href="{{ $temple['logo'] ?? asset('images/logo.gif') }}">
    {{-- Collapsed sidebar is remembered per browser — applied before first paint so the
         page never jumps. --}}
    <script>try { if (localStorage.getItem('admSidebarRail') === '1') document.documentElement.classList.add('adm-rail'); } catch (e) {}</script>

    <link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/css/dataTables.bootstrap5.min.css') }}">
    <link href="{{ asset('vendor/fonts/plus-jakarta-sans/plus-jakarta-sans.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/fonts/inter/inter.css') }}" rel="stylesheet">

    {{-- Page styles first, then the admin theme (admin-theme.css) and the dashboard
         component kit (admin-ui.css) last, so every page shares one look. --}}
    @stack('admin-ui')
    @yield('page-css')
    <link href="{{ asset('css/admin-theme.css') }}?v={{ @filemtime(public_path('css/admin-theme.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/admin-ui.css') }}?v={{ @filemtime(public_path('css/admin-ui.css')) }}" rel="stylesheet">
</head>

<body class="adm-body">
    @php($embed = $embed ?? false)
    @unless($embed)
    @include('layouts.partials.notifications')
    @endunless

    <div class="adm-shell">
        @unless($embed)
        @include('admin.layouts.sidebar')
        @endunless

        <div class="adm-main {{ $embed ? 'adm-main--embed' : '' }}">
            @unless($embed)
            @include('admin.layouts.topbar')
            @endunless

            <main id="content">
                @yield('content')
            </main>
        </div>
    </div>

    <!-- LOGOUT CONFIRMATION -->
    <div class="modal fade logout-modal" id="logoutModal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title"><i class="bi bi-box-arrow-right me-2 text-danger"></i>Log out?</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <p class="mb-0">You'll be signed out and taken to the login page.</p>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-danger" id="confirmLogoutBtn">Log out</button>
          </div>
        </div>
      </div>
    </div>

<script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('vendor/jquery/jquery.min.js') }}"></script>
<script src="{{ asset('vendor/datatables/js/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('vendor/datatables/js/dataTables.bootstrap5.min.js') }}"></script>
<script>
/* Every data table in the admin looks and works the same:
     search   — first in the page's filter bar when the table has one, else a strip at the top
     table
     footer   — "1–25 of 191" · rows per page · pages (paging hides when it all fits)
   Pages only pass what is different (sort order, empty text). */
(function ($) {
    if (!$ || !$.fn.dataTable) return;
    $.extend(true, $.fn.dataTable.defaults, {
        dom: "<'adm-dt__top'f>rt<'adm-dt__bottom'ilp>",
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100],
        autoWidth: false,
        language: {
            search: '', searchPlaceholder: 'Search…',
            lengthMenu: 'Rows per page _MENU_',
            info: '_START_–_END_ of _TOTAL_', infoEmpty: '', infoFiltered: '(filtered from _MAX_)',
            zeroRecords: 'Nothing matches the search or filters.', emptyTable: 'Nothing here yet.',
            paginate: { previous: '‹', next: '›' }
        }
    });
    $(document).on('init.dt', function (e, settings) {
        const wrap = $(settings.nTableWrapper);
        const filter = wrap.find('.dataTables_filter');
        const card = wrap.closest('.dash-card, .card');
        const toolbar = card.length ? card.prevAll('.adm-toolbar').first() : $();
        if (filter.length && toolbar.length && !toolbar.find('.dataTables_filter').length) {
            filter.prependTo(toolbar);
            // Enter in the search must not submit the filter form around it.
            filter.find('input').on('keydown', ev => { if (ev.key === 'Enter') ev.preventDefault(); });
        }
        // Older pages label the box "Search:" with an icon; the box has its own icon and hint.
        filter.find('label').contents().filter(function () { return this.nodeType === 3 || this.tagName === 'I'; }).remove();
        if (!filter.find('input').attr('placeholder')) filter.find('input').attr('placeholder', 'Search…');
        wrap.find('.adm-dt__top').each(function () { if (!this.children.length) this.remove(); });
    });

    // Older pages put their "Add …" button in the page body; it belongs in the top bar
    // with every other page action, in the standard primary style.
    document.addEventListener('DOMContentLoaded', function () {
        const tools = document.querySelector('.adm-appbar__tools');
        if (!tools) return;
        const bell = tools.querySelector(':scope > .dropdown:last-child');
        document.querySelectorAll('#content .page-header :is(a, button)[class*="btn-add"]').forEach(function (btn) {
            btn.className = 'btn btn-primary';
            btn.removeAttribute('style');
            tools.insertBefore(btn, bell);
        });
    });
    $(document).on('draw.dt', function (e, settings) {
        const api = new $.fn.dataTable.Api(settings);
        const info = api.page.info();
        const wrap = $(settings.nTableWrapper);
        wrap.find('.dataTables_paginate').toggle(info.pages > 1);
        wrap.find('.dataTables_length').toggle(info.recordsDisplay > 10);
        wrap.find('.adm-dt__bottom').toggle(info.recordsDisplay > 0);
    });
})(window.jQuery);
</script>
<script>
(function () {
    const root = document.documentElement;
    const desktop = () => window.matchMedia('(min-width: 992px)').matches;

    // Menu button: desktop toggles the icon rail (remembered), tablet/phone opens the drawer.
    const toggle = document.getElementById('menuToggle');
    if (toggle) {
        toggle.addEventListener('click', function () {
            if (desktop()) {
                const rail = root.classList.toggle('adm-rail');
                try { localStorage.setItem('admSidebarRail', rail ? '1' : '0'); } catch (e) {}
            } else {
                root.classList.toggle('adm-sb-open');
            }
        });
    }
    document.querySelectorAll('[data-sb-close]').forEach(el => el.addEventListener('click', () => root.classList.remove('adm-sb-open')));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') root.classList.remove('adm-sb-open'); });

    // Sidebar groups: remember which ones are open; in the rail, clicking a group opens
    // the full sidebar on that group instead of an invisible list.
    document.querySelectorAll('[data-nav-group]').forEach(function (group) {
        const key = 'admNav.' + group.dataset.navGroup;
        try {
            const saved = localStorage.getItem(key);
            if (saved !== null && !group.open) group.open = saved === '1';
        } catch (e) {}
        group.addEventListener('toggle', function () { try { localStorage.setItem(key, group.open ? '1' : '0'); } catch (e) {} });
        group.querySelector('summary').addEventListener('click', function (e) {
            if (desktop() && root.classList.contains('adm-rail')) {
                e.preventDefault();
                root.classList.remove('adm-rail');
                try { localStorage.setItem('admSidebarRail', '0'); } catch (e2) {}
                group.open = true;
            }
        });
    });

    // Logout
    document.addEventListener('DOMContentLoaded', function () {
        const btn = document.getElementById('confirmLogoutBtn');
        if (btn) btn.addEventListener('click', () => { window.location.href = '{{ route('logout') }}'; });
    });
})();
</script>

@yield('page-js')
</body>
</html>
