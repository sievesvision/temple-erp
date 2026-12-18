{{-- Sends the page to the login screen as soon as the session runs out (see
     public/js/session-timeout.js). Signed-in pages only. --}}
@auth
<script>window.SESSION_TIMEOUT = { lifetime: {{ (int) config('session.lifetime') * 60 }}, keepAliveUrl: @json(route('session.keep-alive')) };</script>
<script src="{{ asset('js/session-timeout.js') }}?v={{ @filemtime(public_path('js/session-timeout.js')) }}"></script>
{{-- Back after Logout: if the browser restores this page from its back/forward cache,
     reload it so the server decides (signed out -> login), never showing a stale page. --}}
<script>window.addEventListener('pageshow', function (e) { if (e.persisted) { window.location.reload(); } });</script>
@endauth
