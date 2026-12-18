{{-- Sends the page to the login screen as soon as the session runs out (see
     public/js/session-timeout.js). Signed-in pages only. --}}
@auth
<script>window.SESSION_TIMEOUT = { lifetime: {{ (int) config('session.lifetime') * 60 }}, keepAliveUrl: @json(route('session.keep-alive')) };</script>
<script src="{{ asset('js/session-timeout.js') }}?v={{ @filemtime(public_path('js/session-timeout.js')) }}"></script>
@endauth
