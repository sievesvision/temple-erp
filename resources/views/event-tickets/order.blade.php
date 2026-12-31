@php
    $evKey = $event->slug ?? $event->event_id;
    $cur = $temple['currency'] ?? 'AUD';
    $sym = $cur === 'AUD' ? '$' : $cur . ' ';
    $money = fn ($v) => $sym . number_format((float) $v, 2);
    $title = 'Booking ' . $order->reference;
    $bookingAnswers = ($order->answers ?? [])['booking'] ?? [];
@endphp
<!doctype html>
<html lang="en">
<head>
    @include('event-tickets.partials.admin-head')
    <title>{{ $order->reference }} · Tickets</title>
</head>
<body>
@include('partials.test-banner')
@include('event-tickets.partials.admin-top')
<div class="container-xxl py-3">
    <a href="{{ route('admin.events.tickets', $evKey) }}?tab=orders" class="small"><i class="bi bi-arrow-left"></i> All bookings</a>
    @if(session('success'))<div class="alert alert-success mt-2">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger mt-2">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger mt-2">{{ $errors->first() }}</div>@endif

    <div class="row g-3 mt-1">
        <div class="col-lg-8">
            <div class="et-card">
                <div class="hd"><h2><span class="mono">{{ $order->reference }}</span> <span class="pill p-{{ $order->status }} ms-1">{{ $order->status }}</span></h2>
                    <div class="d-flex gap-2 flex-wrap">
                        @if($order->status === 'Paid')
                            <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ route('admin.events.tickets.print', [$evKey, $order->id]) }}"><i class="bi bi-printer"></i> Print</a>
                            <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ $viewUrl }}"><i class="bi bi-box-arrow-up-right"></i> Buyer's page</a>
                        @endif
                        @if($order->stripe_session_id && $order->status !== 'Paid')
                            <form method="POST" action="{{ route('admin.events.tickets.order.checkStripe', [$evKey, $order->id]) }}">@csrf<button class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-repeat"></i> Check Stripe</button></form>
                        @endif
                    </div>
                </div>
                <div class="bd">
                    <div class="row g-3">
                        <div class="col-md-4"><div class="muted small">Booked</div><div>{{ $order->created_at->format('d M Y, g:i A') }}</div></div>
                        <div class="col-md-4"><div class="muted small">Channel</div><div>{{ $order->channelLabel() }}@if($order->seller) · {{ $order->seller->name }}@endif @if($order->book) · {{ $order->book->label }}@endif</div></div>
                        <div class="col-md-4"><div class="muted small">Payment</div><div>{{ $order->payment_method ?: '—' }} @if($order->transaction_id)<span class="mono small muted">{{ $order->transaction_id }}</span>@endif</div></div>
                        @if($order->session)<div class="col-md-4"><div class="muted small">Session</div><div>{{ $order->session->displayName() }}</div></div>@endif
                        @if($order->paid_at)<div class="col-md-4"><div class="muted small">Paid</div><div>{{ $order->paid_at->format('d M Y, g:i A') }}</div></div>@endif
                        @if($order->emailed_at)<div class="col-md-4"><div class="muted small">Tickets emailed</div><div>{{ $order->emailed_at->format('d M Y, g:i A') }}</div></div>@endif
                    </div>
                    <table class="et mt-3"><tbody>
                        @foreach($order->items as $item)<tr><td>{{ $item->quantity }} × {{ $item->ticket_name }} @if($item->seats_per_ticket > 1)<span class="muted">({{ $item->seats_per_ticket }} seats each)</span>@endif</td><td class="text-end">{{ $money($item->line_total) }}</td></tr>@endforeach
                        @if($order->discount_amount > 0)<tr><td>Discount {{ $order->promo_code }}{{ $order->channel === 'comp' ? ' (complimentary)' : '' }}</td><td class="text-end">− {{ $money($order->discount_amount) }}</td></tr>@endif
                        @if($order->donation_amount > 0)<tr><td>Donation @if($order->donation_record_id)<span class="muted small">recorded as donation G-{{ str_pad($order->donation_record_id, 6, '0', STR_PAD_LEFT) }}</span>@endif</td><td class="text-end">{{ $money($order->donation_amount) }}</td></tr>@endif
                        @if($order->fee_amount > 0)<tr><td>{{ $settings->fee_label }}</td><td class="text-end">{{ $money($order->fee_amount) }}</td></tr>@endif
                        <tr><td class="fw-bold">Total</td><td class="text-end fw-bold">{{ $money($order->total_amount) }}</td></tr>
                        @if($order->refunded_amount > 0)<tr><td class="text-danger">Refunded</td><td class="text-end text-danger">− {{ $money($order->refunded_amount) }}</td></tr>@endif
                    </tbody></table>
                    @if($bookingAnswers)
                        <div class="sec-title">Answers</div>
                        @foreach($bookingAnswers as $qid => $ans)@if($ans !== '')<div><span class="muted">{{ $questions[$qid]->label ?? 'Question' }}:</span> {{ $ans }}</div>@endif @endforeach
                    @endif
                    @if($order->notes)<div class="sec-title">Notes</div><div style="white-space:pre-line;">{{ $order->notes }}</div>@endif
                </div>
            </div>

            <div class="et-card">
                <div class="hd"><h2>Tickets ({{ $order->passes->sum('seats') }} people)</h2></div>
                <div class="bd p-0">
                    <form method="POST" action="{{ route('admin.events.tickets.order.update', [$evKey, $order->id]) }}" id="namesForm">
                        @csrf
                        <table class="et"><thead><tr><th>Ticket</th><th>Seat</th><th>Name</th><th>Checked in</th></tr></thead><tbody>
                        @forelse($order->passes as $pass)
                            @foreach($pass->attendees as $a)
                            <tr>
                                <td class="mono">{{ $pass->pass_number }} @if($pass->status !== 'valid')<span class="pill p-Cancelled">{{ $pass->status }}</span>@endif</td>
                                <td>{{ $pass->type->name ?? '' }} · {{ $a->seat_label ?: $a->seat_no }}</td>
                                <td><input class="form-control form-control-sm" name="attendee[{{ $a->id }}]" value="{{ $a->attendee_name }}" maxlength="255"></td>
                                <td>@if($a->checked_in_at){{ $a->checked_in_at->format('d M g:i A') }} <span class="muted small">{{ $a->checker->name ?? '' }}</span>@else<span class="muted">—</span>@endif</td>
                            </tr>
                            @endforeach
                        @empty
                            <tr><td colspan="4" class="muted text-center py-3">No tickets issued{{ $order->status === 'Held' ? ' yet — waiting for payment' : '' }}.</td></tr>
                        @endforelse
                        </tbody></table>
                        <input type="hidden" name="customer_name" value="{{ $order->customer_name }}"><input type="hidden" name="email" value="{{ $order->email }}"><input type="hidden" name="mobile" value="{{ $order->mobile }}"><input type="hidden" name="notes" value="{{ $order->notes }}">
                        @if($order->passes->isNotEmpty())<div class="p-3 text-end"><button class="btn btn-sm btn-maroon">Save names</button></div>@endif
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="et-card"><div class="hd"><h2>Buyer</h2></div><div class="bd">
                <form method="POST" action="{{ route('admin.events.tickets.order.update', [$evKey, $order->id]) }}" class="row g-2">
                    @csrf
                    <div class="col-12"><label class="form-label">Name</label><input class="form-control" name="customer_name" value="{{ $order->customer_name }}" maxlength="255"></div>
                    <div class="col-12"><label class="form-label">Email</label><input class="form-control" type="email" name="email" value="{{ $order->email }}" maxlength="255"></div>
                    <div class="col-12"><label class="form-label">Mobile</label><input class="form-control" name="mobile" value="{{ $order->mobile }}" maxlength="30"></div>
                    <div class="col-12"><label class="form-label">Notes</label><textarea class="form-control" name="notes" rows="2" maxlength="3000">{{ $order->notes }}</textarea></div>
                    <div class="col-12"><button class="btn btn-sm btn-outline-secondary">Save details</button></div>
                </form>
            </div></div>

            @if($order->status === 'Paid' && $canSell)
            <div class="et-card"><div class="hd"><h2>Email tickets</h2></div><div class="bd">
                <form method="POST" action="{{ route('admin.events.tickets.order.resend', [$evKey, $order->id]) }}" class="d-flex gap-2">
                    @csrf<input class="form-control" type="email" name="email" value="{{ $order->email }}" placeholder="email" required><button class="btn btn-maroon text-nowrap">Send</button>
                </form>
                <div class="help">To transfer tickets: change the names above, update the email, then send.</div>
            </div></div>
            @endif

            @if($canManage && in_array($order->status, ['Paid', 'Held'], true))
            <div class="et-card"><div class="hd"><h2 class="text-danger">Cancel or refund</h2></div><div class="bd">
                <form method="POST" action="{{ route('admin.events.tickets.order.cancel', [$evKey, $order->id]) }}" class="row g-2" onsubmit="return confirm('Cancel this booking? Its tickets stop working at the door.');">
                    @csrf
                    <div class="col-12"><label class="form-label">Refund</label>
                        <select class="form-select" name="refund_via">
                            @if($order->status === 'Paid' && $order->payment_method === 'Stripe' && str_starts_with((string) $order->transaction_id, 'pi_'))<option value="stripe">Refund the card through Stripe</option>@endif
                            @if($order->status === 'Paid' && $order->total_amount > 0)<option value="manual">Refunded outside the system (cash back / EFTPOS terminal)</option>@endif
                            <option value="none">No refund — just cancel</option>
                        </select>
                    </div>
                    <div class="col-12"><label class="form-label">Refund amount</label><input class="form-control" type="number" step="0.01" min="0" max="{{ $order->total_amount }}" name="refund_amount" value="{{ number_format((float) $order->total_amount, 2, '.', '') }}"></div>
                    <div class="col-12"><label class="form-label">Reason</label><input class="form-control" name="note" maxlength="500"></div>
                    <div class="col-12"><button class="btn btn-outline-danger w-100">Cancel booking</button></div>
                    <div class="col-12 help">EFTPOS card refunds: do the refund on the terminal first, then record it here. A donation added to the booking is a separate donation record and isn't refunded here.</div>
                </form>
            </div></div>
            @endif
        </div>
    </div>
</div>
<script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
</body>
</html>
