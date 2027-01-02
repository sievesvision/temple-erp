{{-- Tickets laid out 4 to an A4 page with cut lines. Needs $tickets (EventTicketDesign
     ticket arrays), $design, $logo, $event, $temple, $sym. Pass $book to give each ticket a
     counterfoil stub (kept in the book, with lines for the buyer's name).
     Styles: partials/ticket-sheet-styles. --}}
@php
    $perPage = 4;
    $pages = array_chunk(array_values($tickets), $perPage);
    $book = $book ?? null;
@endphp
@foreach($pages as $page)
<div class="tks-page">
    @php $rows = count($page); $cutEnd = 8.5 + $rows * 70 + ($rows < $perPage ? 5 : 8.5); @endphp
    @for($i = 0; $i <= $rows; $i++)
        <div class="tks-cut-h" style="top: {{ 8.5 + $i * 70 }}mm;">@if($i < $rows || $rows < $perPage)<i>&#9986;</i>@endif</div>
    @endfor
    <div class="tks-cut-v" style="left: 8mm; height: {{ $cutEnd }}mm;"></div>
    <div class="tks-cut-v" style="right: 8mm; height: {{ $cutEnd }}mm;"></div>
    @foreach($page as $t)
    <div class="tks-slot">
        <div class="tks-fit">
            @include('event-tickets.partials.ticket-paper', ['d' => $design, 't' => $t, 'logo' => $logo, 'foil' => $book ? $book->label : null])
        </div>
    </div>
    @endforeach
</div>
@endforeach
