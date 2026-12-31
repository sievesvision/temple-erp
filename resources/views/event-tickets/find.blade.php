<!doctype html>
<html lang="en">
<head>
    @include('event-tickets.partials.public-head')
    <title>Find my tickets · {{ $event->event_name }}</title>
</head>
<body>
<div class="hero">
    <div class="container" style="max-width:640px;">
        <a class="back" href="{{ route('event-tickets.show', $event->slug) }}"><i class="bi bi-arrow-left"></i> Tickets</a>
        <div class="kicker mt-3">Find my booking</div>
        <h1>{{ $event->event_name }}</h1>
    </div>
</div>
<div class="container py-4" style="max-width:640px;">
    @if($sent)
        <div class="notice n-ok">If we found a paid booking for that email, the tickets are on their way. Check your inbox (and spam folder) in a few minutes.</div>
    @endif
    <div class="card-x">
        <p class="small-muted">Enter the email you booked with and we will email your tickets again.</p>
        <form method="POST" action="{{ route('event-tickets.find', $event->slug) }}" class="row g-3">
            @csrf
            <div class="col-md-7"><label class="form-label">Email</label><input type="email" name="email" class="form-control" required maxlength="255"></div>
            <div class="col-md-5"><label class="form-label">Booking reference (optional)</label><input name="reference" class="form-control text-uppercase" maxlength="30"></div>
            <div class="col-12"><button class="btn-main"><i class="bi bi-envelope"></i> Email my tickets</button></div>
        </form>
    </div>
</div>
</body>
</html>
