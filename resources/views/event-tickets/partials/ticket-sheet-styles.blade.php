{{-- A4 sheets holding 4 tickets each, with dashed cut lines, and the printed ticket
     (partials/ticket-paper). Used by the counter print and paper books. Needs $d; include
     after ticket-card-styles (which gives .etk-bg). --}}
<style>
    @page { size: A4; margin: 0; }
    html, body { margin: 0; }
    body { background: #E5E7EB; --etk-page: #FFFFFF; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .tks-page { width: 210mm; height: 296mm; margin: 6mm auto; background: #FFFFFF; position: relative; box-sizing: border-box;
        padding: 8.5mm 8mm; overflow: hidden; box-shadow: 0 2px 12px rgba(0, 0, 0, .15); break-after: page; page-break-after: always; }
    .tks-page:last-of-type { break-after: auto; page-break-after: auto; }
    .tks-slot { height: 70mm; box-sizing: border-box; padding: 3.5mm 3mm; display: flex; align-items: center; }
    .tks-fit { flex: 1 1 auto; min-width: 0; height: 100%; overflow: hidden; }

    /* Cut lines: full-width dashes between the 4 rows, and down both margins. */
    .tks-cut-h { position: absolute; left: 0; right: 0; height: 0; border-top: 1px dashed #8A8F98; }
    .tks-cut-v { position: absolute; top: 0; width: 0; border-left: 1px dashed #8A8F98; }
    .tks-cut-h i { position: absolute; left: 2.5mm; top: -2.3mm; font-style: normal; font-size: 3.6mm; line-height: 1; color: #6B7280; background: #FFFFFF; padding: 0 .8mm; font-family: 'Segoe UI Symbol', 'DejaVu Sans', sans-serif; }

    /* The printed ticket: fills its 63 mm row, QR and number inside the design. */
    .etkp-outer { width: 100%; height: 100%; border-collapse: separate; border-spacing: 0; table-layout: fixed; border-radius: 12px;
        font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Arial, sans-serif; color: #1A1A1A; }
    .etkp-outer > tbody > tr > td, .etkp-outer > tr > td { padding: 0; vertical-align: top; }
    .etkp-filled { border: 2px solid {{ $d['accent_dark'] }}; }
    .etkp-light { border: 1.5px solid #CFCAC2; background: #FFFFFF; }
    .etkp-buyer { height: 100%; border-radius: 10px; overflow: hidden; }
    .has-foil .etkp-buyer { border-radius: 0 10px 10px 0; }
    .etkp-filled .etkp-buyer { color: {{ $d['on_accent'] }}; }
    .etkp { width: 100%; height: 100%; border-collapse: separate; border-spacing: 0; table-layout: fixed; }
    .etkp td { vertical-align: top; }
    .etkp table { border-collapse: collapse; width: 100%; }

    /* Counterfoil stub on the left of book tickets: kept in the book when the ticket is torn off. */
    .etkp-foil { width: 46mm; background: #FFFFFF; color: #1A1A1A; text-align: center; padding: 9px 10px 7px !important; vertical-align: middle !important;
        border-right: 2px dashed {{ $d['accent_dark'] }}; border-radius: 10px 0 0 10px; position: relative; }
    .etkp-light .etkp-foil { border-right: 1.5px dashed #CFCAC2; }
    .etkp-foil .etkp-lbl { color: #6B6B6B; opacity: 1; }
    .etkp-foilnum { font-size: 15px; margin-top: 1px; }
    .etkp-foil-sm { font-size: 8.5px; color: #555555; line-height: 1.3; margin-top: 2px; }
    .etkp-foil-lbl { font-size: 7.5px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: #6B6B6B; text-align: left; margin-top: 7px; }
    .etkp-foil-line { border-bottom: 1px solid #9A948C; height: 15px; }
    .etkp-keep { margin-top: 5px; font-size: 7px; letter-spacing: 1px; text-transform: uppercase; color: #8A8580; }
    .etkp-foil::before, .etkp-foil::after { content: ''; position: absolute; right: -11px; width: 20px; height: 20px; border-radius: 50%; background: #FFFFFF; border: 2px solid {{ $d['accent_dark'] }}; }
    .etkp-light .etkp-foil::before, .etkp-light .etkp-foil::after { border: 1.5px solid #CFCAC2; }
    .etkp-foil::before { top: -12px; clip-path: inset(50% 0 0 0); }
    .etkp-foil::after { bottom: -12px; clip-path: inset(0 0 50% 0); }
    .etkp-edge { width: 9px; background: {{ $d['accent'] }}; }
    .etkp-main { padding: 9px 12px 0 14px; }
    .etkp-side { width: 31mm; padding: 9px 10px 9px 0; vertical-align: middle !important; text-align: center; }
    .etkp-fine { padding: 0 12px 7px 14px; vertical-align: bottom !important; font-size: 8px; line-height: 1.3; height: 1px; }
    .etkp-fine > div { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .etkp-muted { color: {{ $d['on_accent_muted'] }}; }
    .etkp-light .etkp-muted { color: #555555; }
    .etkp-xs { font-size: 9px; line-height: 1.3; vertical-align: middle !important; }
    .etkp-logo { height: 28px; width: auto; max-width: 110px; display: block; }
    .etkp-admit { display: inline-block; padding: 2px 8px; border: 1px solid {{ $d['on_accent_muted'] }}; border-radius: 99px; font-size: 8.5px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
    .etkp-light .etkp-admit { border-color: {{ $d['accent'] }}; color: {{ $d['accent_dark'] }}; }
    .etkp-title { font-size: 17px; font-weight: bold; line-height: 1.15; margin: 5px 0 1px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .etkp-light .etkp-title { color: {{ $d['accent_dark'] }}; }
    .etkp-sub { font-size: 10.5px; line-height: 1.25; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .etkp-facts { margin-top: 6px; }
    .etkp-facts td { padding-right: 12px; }
    .etkp-facts td.nw { white-space: nowrap; width: 1%; }
    .etkp-lbl { font-size: 7.5px; font-weight: bold; letter-spacing: 1.2px; text-transform: uppercase; opacity: .85; }
    .etkp-val { font-size: 11px; font-weight: bold; line-height: 1.25; }
    .etkp-clip { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .etkp-namerow { margin-top: 8px; }
    .etkp-namerow td.nw { padding-right: 6px; }
    .etkp-write { height: 17px; border-bottom: 1.5px solid #9A948C; margin-right: 12px; }
    .etkp-filled .etkp-write { height: 20px; background: #FFFFFF; border: 0; border-radius: 5px; }
    .etkp-qrbox { display: inline-block; background: #FFFFFF; border-radius: 8px; padding: 6px 6px 5px; color: #1A1A1A; }
    .etkp-light .etkp-qrbox { border: 1px solid #E3DED6; }
    .etkp-qr { width: 29mm; height: 29mm; display: block; }
    .has-foil .etkp-side { width: 28mm; }
    .has-foil .etkp-qr { width: 23mm; height: 23mm; }
    .has-foil .etkp-num { font-size: 11px; }
    .has-foil .etkp-foil .etkp-foilnum { font-size: 15px; }
    .etkp-num { font-family: ui-monospace, Menlo, Consolas, 'Courier New', monospace; font-weight: bold; font-size: 12.5px; letter-spacing: .3px; color: {{ $d['accent_dark'] }}; }
@if($d['on_accent'] === '#FFFFFF' && $d['has_background'])
    .etkp-filled .etkp-main, .etkp-filled .etkp-fine { text-shadow: 0 1px 3px rgba(0, 0, 0, .55); }
@endif

    @media print {
        body { background: #FFFFFF; }
        .tks-page { margin: 0; box-shadow: none; }
    }
</style>
