@php $evKey = $event->slug ?? $event->event_id; @endphp
<div class="et-top">
    <div class="container-xxl d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <div class="crumb">
                @if(\App\Services\EventTicketAccess::canCoordinate($event, auth()->user()))
                <a href="{{ route('admin.events.portal', $evKey) }}"><i class="bi bi-arrow-left"></i> Event portal</a> ·
                @else
                <a href="{{ route('admin.events.pos', $evKey) }}"><i class="bi bi-arrow-left"></i> Donation counter</a> ·
                @endif
                {{ $temple['name'] ?? '' }}
            </div>
            <h1><i class="bi bi-ticket-perforated-fill me-1"></i> {{ $title ?? 'Tickets' }} · {{ $event->event_name }}</h1>
        </div>
        <div class="et-actions d-flex gap-2 flex-wrap">
            @if(\App\Services\EventTicketAccess::canCoordinate($event, auth()->user()))
            <a class="btn btn-sm btn-light" href="{{ route('admin.events.tickets', $evKey) }}"><i class="bi bi-speedometer2"></i> Manager</a>
            @endif
            <a class="btn btn-sm btn-light" href="{{ route('admin.events.tickets.counter', $evKey) }}"><i class="bi bi-cart-plus"></i> Sell</a>
            <a class="btn btn-sm btn-light" href="{{ route('admin.events.tickets.checkin', $evKey) }}"><i class="bi bi-qr-code-scan"></i> Check-in</a>
            @if($event->slug)<a class="btn btn-sm btn-gold" href="{{ route('event-tickets.show', $event->slug) }}" target="_blank"><i class="bi bi-box-arrow-up-right"></i> Public page</a>@endif
        </div>
    </div>
</div>
