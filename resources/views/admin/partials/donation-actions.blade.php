{{-- Actions for one donation row (Donations list, per-event table, event console).
     One visible button — the thing most likely needed next — and the rest under "⋯":

       Pending bank / cash      → Confirm & Send Receipt
       Online payment unclear   → Check status
       Paid with an email       → Resend receipt
       ⋯                        → the others, then Edit / Delete

     An EFT Terminal donation IS the terminal transaction record, and a Paid donation has
     been counted and receipted, so neither can be edited or deleted here — a refund or
     reversal is the correction. Expects $row plus $canEditDonation / $canDeleteDonation. --}}
@php
    $isDevotee = $row->donation_type === 'devotee';
    $type = $isDevotee ? 'devotee' : 'guest';
    $canCheck = $canEditDonation && $row->payment_method === 'Stripe' && in_array($row->payment_status, ['Pending', 'Cancelled'], true);
    $canApprove = $canEditDonation && $row->payment_status === 'Pending'
        && in_array($row->payment_method, $isDevotee ? ['Bank Transfer', 'Bank', 'Cash'] : ['Bank', 'Cash'], true);
    $canResend = $canEditDonation && !empty($row->email) && $row->payment_status === 'Paid';
    $locked = $row->payment_method === 'EFT Terminal' || $row->payment_status === 'Paid';
    $canEdit = $canEditDonation && !$locked;
    $canDelete = $canDeleteDonation && !$locked;
    $primary = $canApprove ? 'approve' : ($canCheck ? 'check' : ($canResend ? 'resend' : null));
    $inMenu = ($canCheck && $primary !== 'check') || ($canResend && $primary !== 'resend') || $canEdit || $canDelete;
    $checkUrl = route('admin.donations.checkStripeStatus', ['type' => $type, 'id' => $row->id]);
    $resendUrl = route('admin.donations.resendReceipt', ['type' => $type, 'id' => $row->id]);
@endphp
<div class="dash-rowact">
    @if($primary === 'approve')
        <form action="{{ route($isDevotee ? 'admin.donations.approveDevotee' : 'admin.donations.approveGuest', $row->id) }}" method="POST" onsubmit="return confirm('Confirm that this payment was received? This marks the donation as paid and emails the receipt immediately.')">
            @csrf
            <button type="submit" class="btn btn-sm btn-success btn-action-approve-prominent" title="Mark as received and email the receipt now"><i class="bi bi-check2-circle me-1"></i>Confirm &amp; Send Receipt</button>
        </form>
    @elseif($primary === 'check')
        <form action="{{ $checkUrl }}" method="POST">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-secondary" title="Ask Stripe for this payment's real status"><i class="bi bi-arrow-repeat me-1"></i>Check status</button>
        </form>
    @elseif($primary === 'resend')
        <form action="{{ $resendUrl }}" method="POST">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-secondary" title="Resend the receipt to {{ $row->email }}"><i class="bi bi-envelope-arrow-up me-1"></i>Resend receipt</button>
        </form>
    @endif

    @if($inMenu)
    <div class="dropdown">
        <button type="button" class="dash-iconbtn" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="More actions" title="More actions"><i class="bi bi-three-dots"></i></button>
        <ul class="dropdown-menu dropdown-menu-end">
            @if($canCheck && $primary !== 'check')
                <li><form action="{{ $checkUrl }}" method="POST">@csrf<button type="submit" class="dropdown-item"><i class="bi bi-arrow-repeat me-2"></i>Check online payment status</button></form></li>
            @endif
            @if($canResend && $primary !== 'resend')
                <li><form action="{{ $resendUrl }}" method="POST">@csrf<button type="submit" class="dropdown-item"><i class="bi bi-envelope-arrow-up me-2"></i>Resend receipt</button></form></li>
            @endif
            @if($canEdit)
                <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#edit{{ $isDevotee ? 'Devotee' : 'Guest' }}DonationModal{{ $row->id }}"><i class="bi bi-pencil-square me-2"></i>Edit</button></li>
            @endif
            @if($canDelete)
                <li><hr class="dropdown-divider"></li>
                <li>
                    <form action="{{ route($isDevotee ? 'admin.donations.deleteDevotee' : 'admin.donations.deleteGuest', $row->id) }}" method="POST" onsubmit="return confirm('Delete this donation record? This cannot be undone.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="dropdown-item text-danger"><i class="bi bi-trash me-2"></i>Delete</button>
                    </form>
                </li>
            @endif
        </ul>
    </div>
    @endif
</div>
