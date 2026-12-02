{{-- Single donation row, shared by the "All Donations" table and each per-event detail
     table on the Manage Donations page. Expects $row (a normalized devotee/guest donation)
     plus the parent view's $temple, $canEditDonation, $canDeleteDonation. --}}
<tr data-type="{{ $row->donation_type }}" data-event="{{ $row->event_id }}" data-status="{{ strtolower($row->payment_status) }}" data-method="{{ strtolower($row->payment_method) }}" data-date="{{ $row->donation_date }}">
    <td>
        @if($row->donation_type === 'devotee')
            <span class="dash-badge dash-badge--blue">Devotee</span>
        @else
            <span class="dash-badge dash-badge--slate">Guest</span>
        @endif
    </td>
    <td><strong>{{ $row->display_id }}</strong></td>
    <td><span class="fw-semibold text-dark">{{ $row->display_name }}</span></td>
    <td>
        <div class="small text-dark">{{ $row->mobile ?? 'No mobile' }}</div>
        <div class="small text-muted">{{ $row->email ?? 'No email' }}</div>
    </td>
    <td><span class="fw-bold">{{ $temple['currency'] }} {{ number_format($row->amount, 2) }}</span></td>
    <td>{{ $purposeOverride ?? $row->display_purpose }}</td>
    <td>{{ \App\Services\PaymentMethods::label($row->payment_method) }}</td>
    <td>
        <code class="small text-dark d-inline-block text-truncate" style="max-width: 110px;" title="{{ $row->transaction_id }}">{{ $row->transaction_id }}</code>
        @if(!empty($row->linkly_txn_ref))
        <div class="small text-muted text-truncate" style="max-width: 110px;" title="Linkly reference: {{ $row->linkly_txn_ref }}">Linkly: {{ $row->linkly_txn_ref }}</div>
        @endif
    </td>
    <td>{{ date('d M Y', strtotime($row->donation_date)) }}</td>
    <td>
        @php
            $rowStatusColor = ['Paid' => 'green', 'Pending' => 'amber', 'Partially Paid' => 'amber', 'Pledge' => 'violet', 'Cancelled' => 'slate', 'Failed' => 'red'][$row->payment_status] ?? 'slate';
        @endphp
        <span class="dash-badge dash-badge--{{ $rowStatusColor }}">{{ $row->payment_status === 'Partially Paid' ? 'Part paid' : $row->payment_status }}</span>
    </td>
    <td class="text-end">
        @include('admin.partials.donation-actions', ['row' => $row])
    </td>
</tr>
