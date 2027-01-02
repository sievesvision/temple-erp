{{-- Styles for partials/ticket-card. Needs $d (EventTicketDesign::for) and $medium
     ('screen' for pages, 'pdf' for the PDF renderer). Tables only, no flex/variables, so
     dompdf draws the same ticket as the browser. Include once per page. --}}
@php
    $bgSrc = \App\Services\EventTicketDesign::backgroundSrc($d);
    $screen = ($medium ?? 'screen') === 'screen';
@endphp
<style>
    .etk { width: 100%; border-collapse: separate; border-spacing: 0; margin: 0 0 16px; page-break-inside: avoid;
        font-family: {!! $screen ? "'Inter', system-ui, -apple-system, 'Segoe UI', Arial, sans-serif" : "'DejaVu Sans', sans-serif" !!}; color: #1A1A1A; }
    .etk td { vertical-align: top; }
    .etk table { border-collapse: collapse; width: 100%; }
    .etk .etk-lbl { font-size: 8px; font-weight: bold; letter-spacing: 1.3px; text-transform: uppercase; }
    .etk .etk-val { font-size: 12px; font-weight: bold; line-height: 1.3; }
    .etk .etk-num { font-family: {!! $screen ? "ui-monospace, Menlo, Consolas, monospace" : "'DejaVu Sans Mono', monospace" !!}; font-weight: bold; letter-spacing: .5px; }
    .etk .etk-title { font-size: 21px; font-weight: bold; line-height: 1.15; margin: 8px 0 2px; }
    .etk .etk-sub { font-size: 12px; line-height: 1.3; }
    .etk .etk-small { font-size: 9px; line-height: 1.35; }
    .etk .etk-logo { height: 40px; width: auto; max-width: 140px; }
    .etk .etk-qr-img { width: 118px; height: 118px; }
    .etk .etk-facts td { padding: 0 12px 0 0; }
    .etk .etk-gap { height: 9px; }
    .etk .etk-facts td.etk-nw { white-space: nowrap; }
    .etk .etk-write { min-width: 150px; height: 15px; border-bottom: 1px solid currentColor; opacity: .8; }
    .etk-bg { background-color: {{ $d['accent'] }};@if($bgSrc) background-image: url('{{ $bgSrc }}'); background-size: cover; background-position: center center; background-repeat: no-repeat;@endif }

    /* Classic: coloured ticket, tear-off stub on the right. */
    .etk-classic { border: 2px solid {{ $d['accent_dark'] }}; border-radius: 12px; }
    .etk-classic .etk-main { color: {{ $d['on_accent'] }}; padding: 14px 18px 12px; border-radius: 10px 0 0 10px; }
    .etk-classic .etk-main .etk-lbl, .etk-classic .etk-main .etk-sub, .etk-classic .etk-main .etk-small { color: {{ $d['on_accent_muted'] }}; }
    .etk-classic .etk-stub { width: 30%; background: #FFFFFF; border-left: 2px dashed {{ $d['accent_dark'] }}; text-align: center; padding: 12px 10px 10px; border-radius: 0 10px 10px 0; }
    .etk-classic .etk-stub .etk-lbl, .etk-banner .etk-qr .etk-lbl, .etk-minimal .etk-lbl { color: #6B6B6B; }
    .etk-classic .etk-stub .etk-num { font-size: 15px; color: {{ $d['accent_dark'] }}; }
    .etk .etk-admit { display: inline-block; padding: 2px 8px; border: 1px solid {{ $d['on_accent_muted'] }}; border-radius: 99px; font-size: 9px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: {{ $d['on_accent'] }}; }

    /* Banner: picture band on top, details and QR below, ticket number along the foot. */
    .etk-banner { border: 1.5px solid #D9D4CC; border-radius: 12px; background: #FFFFFF; }
    .etk-banner .etk-band { color: {{ $d['on_accent'] }}; padding: 14px 18px; border-radius: 10px 10px 0 0; }
    .etk-banner .etk-band .etk-sub, .etk-banner .etk-band .etk-small { color: {{ $d['on_accent_muted'] }}; }
    .etk-banner .etk-body { padding: 12px 18px 8px; }
    .etk-banner .etk-body .etk-lbl { color: #6B6B6B; }
    .etk-banner .etk-qr { width: 30%; text-align: center; padding: 10px 12px 6px; }
    .etk-banner .etk-foot { background: {{ $d['accent_soft'] }}; border-top: 2px dashed {{ $d['accent'] }}; padding: 8px 18px; border-radius: 0 0 10px 10px; }
    .etk-banner .etk-foot .etk-num { font-size: 16px; color: {{ $d['accent_dark'] }}; }

    /* Minimal: white ticket, colour edge, little ink. */
    .etk-minimal { border: 1.5px solid #CFCAC2; border-radius: 10px; background: #FFFFFF; }
    .etk-minimal .etk-edge { width: 10px; background: {{ $d['accent'] }}; border-radius: 8px 0 0 8px; }
    .etk-minimal .etk-body { padding: 12px 16px 10px; }
    .etk-minimal .etk-title { color: {{ $d['accent_dark'] }}; }
    .etk-minimal .etk-sub, .etk-minimal .etk-small { color: #555555; }
    .etk-minimal .etk-qr { width: 28%; text-align: center; padding: 12px 10px 8px; border-left: 1.5px dashed #CFCAC2; }
    .etk-minimal .etk-qr .etk-num { font-size: 15px; color: {{ $d['accent_dark'] }}; }
    .etk-minimal .etk-admit, .etk-banner .etk-body .etk-admit, .etk-banner .etk-qr .etk-admit { border-color: {{ $d['accent'] }}; color: {{ $d['accent_dark'] }}; }

    .etk .etk-checked { display: inline-block; margin-top: 4px; padding: 2px 8px; border-radius: 99px; background: #DCFCE7; color: #166534; font-size: 10px; font-weight: bold; }
@if($screen)
@if($d['on_accent'] === '#FFFFFF' && $d['has_background'])
    .etk-classic .etk-main, .etk-banner .etk-band { text-shadow: 0 1px 3px rgba(0, 0, 0, .55); }
@endif
    .etk-wrap { max-width: 720px; margin: 0 auto 16px; position: relative; }
    .etk-wrap .etk { margin: 0; box-shadow: 0 6px 18px rgba(15, 23, 42, .08); }
    .etk-wrap.is-checked .etk { opacity: .6; }
    /* Punched notches where the stub tears off. */
    .etk-classic .etk-stub { position: relative; }
    .etk-classic .etk-stub::before, .etk-classic .etk-stub::after { content: ''; position: absolute; left: -11px; width: 20px; height: 20px; border-radius: 50%; background: var(--etk-page, #F6F4F1); border: 2px solid {{ $d['accent_dark'] }}; }
    .etk-classic .etk-stub::before { top: -12px; clip-path: inset(50% 0 0 0); }
    .etk-classic .etk-stub::after { bottom: -12px; clip-path: inset(0 0 50% 0); }
    @media (max-width: 560px) {
        .etk-classic .etk-main, .etk-classic .etk-stub, .etk-banner .etk-body, .etk-banner .etk-qr, .etk-minimal .etk-body, .etk-minimal .etk-qr { display: block; width: auto; }
        .etk-classic .etk-main { border-radius: 10px 10px 0 0; }
        .etk-classic .etk-stub { border-left: 0; border-top: 2px dashed {{ $d['accent_dark'] }}; border-radius: 0 0 10px 10px; }
        .etk-classic .etk-stub::before, .etk-classic .etk-stub::after { display: none; }
        .etk-minimal .etk-qr { border-left: 0; border-top: 1.5px dashed #CFCAC2; }
        .etk-minimal .etk-edge { display: none; }
        .etk .etk-qr-img { width: 170px; height: 170px; }
        .etk .etk-title { font-size: 19px; }
    }
    @media print { .etk-wrap .etk { box-shadow: none; } }
@endif
</style>
