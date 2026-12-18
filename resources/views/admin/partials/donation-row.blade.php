{{-- One donation row, for the Donations list. Columns: Date · Donor · Event / purpose ·
     Method · Amount · Status · Actions. The reference, contact and terminal ref sit under the
     main value (still searchable). Expects $row plus the parent view's $canEditDonation /
     $canDeleteDonation. --}}
@php
    $rowStatusColor = ['Paid' => 'green', 'Pending' => 'amber', 'Partially Paid' => 'amber', 'Pledge' => 'violet', 'Cancelled' => 'slate', 'Failed' => 'red'][$row->payment_status] ?? 'slate';
    $contact = collect([$row->email ?? null, $row->mobile ?? null])->filter()->implode(' · ');
@endphp
<tr data-type="{{ $row->donation_type }}" data-event="{{ $row->event_id }}" data-status="{{ strtolower($row->payment_status) }}" data-method="{{ strtolower($row->payment_method) }}" data-date="{{ $row->donation_date }}">
    <td class="text-nowrap" data-order="{{ $row->donation_date }} {{ $row->created_at }}">{{ date('j M Y', strtotime($row->donation_date)) }}<small class="dash-sub">{{ $row->display_id }}</small></td>
    <td>
        <span class="dash-strong">{{ $row->display_name ?: 'Anonymous' }}</span>
        <small class="dash-sub">{{ $row->donation_type === 'devotee' ? 'Devotee' : 'Guest' }}@if($contact) · {{ $contact }}@endif</small>
    </td>
    <td>{{ $row->display_purpose }}</td>
    <td class="text-nowrap">
        {{ \App\Services\PaymentMethods::label($row->payment_method) }}
        @if($row->transaction_id)<small class="dash-sub dash-trunc" title="{{ $row->transaction_id }}">{{ $row->transaction_id }}</small>@endif
        @if(!empty($row->linkly_txn_ref))<small class="dash-sub dash-trunc" title="Linkly reference: {{ $row->linkly_txn_ref }}">Linkly {{ $row->linkly_txn_ref }}</small>@endif
    </td>
    <td class="num" data-order="{{ $row->amount }}"><strong>{{ \App\Services\AdminDashboard::money((float) $row->amount, 2) }}</strong></td>
    <td><span class="dash-badge dash-badge--{{ $rowStatusColor }}">{{ $row->payment_status === 'Partially Paid' ? 'Part paid' : $row->payment_status }}</span></td>
    <td class="dash-col-actions">@include('admin.partials.donation-actions', ['row' => $row])</td>
</tr>
