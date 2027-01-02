{{-- Tickets laid out 4 to an A4 page with cut lines. Needs $tickets (EventTicketDesign
     ticket arrays), $design, $logo, $event, $temple, $sym. Pass $book to add a counterfoil
     (kept in the book, with lines for the buyer's name) beside each ticket.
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
        @if($book)
        <div class="tks-foil">
            <div class="num">{{ $t['number'] }}</div>
            <div class="sm">{{ $t['type'] }}@if($t['price'] !== null) · {{ $sym }}{{ number_format($t['price'], 2) }}@endif</div>
            <div class="sm">{{ $book->label }}</div>
            <div class="lbl">Name</div><div class="line"></div>
            <div class="lbl">Phone</div><div class="line"></div>
            <div class="sm" style="margin-top:2.6mm;">Paid &#9744; Cash &#9744; Other</div>
            <div class="keep">Counterfoil · keep in book</div>
        </div>
        <div class="tks-perf"><i>&#9986;</i></div>
        @endif
        <div class="tks-fit">
            @include('event-tickets.partials.ticket-card', ['d' => $design, 't' => $t, 'logo' => $logo, 'medium' => 'screen', 'paper' => true])
        </div>
    </div>
    @endforeach
</div>
@endforeach
<script>
    // Shrink any ticket that is taller than its row, keeping it full width.
    (function () {
        function fit() {
            document.querySelectorAll('.tks-fit').forEach(function (box) {
                var t = box.firstElementChild;
                if (!t) { return; }
                t.style.zoom = ''; t.style.width = '';
                for (var n = 0; n < 3; n++) {
                    var s = Math.min(1, box.getBoundingClientRect().height / t.getBoundingClientRect().height);
                    if (s >= 0.995) { break; }
                    var z = (parseFloat(t.style.zoom) || 1) * s;
                    t.style.zoom = z;
                    t.style.width = (box.clientWidth / z) + 'px';
                }
            });
        }
        if (document.readyState === 'complete') { fit(); } else { window.addEventListener('load', fit); }
        window.__tksFit = fit;
    })();
</script>
