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

    /* Paper books: counterfoil kept in the book, perforation, then the ticket. */
    .tks-foil { flex: 0 0 42mm; height: 100%; box-sizing: border-box; padding: 1mm 4mm 1mm 1mm; display: flex; flex-direction: column; justify-content: center;
        font-family: Arial, Helvetica, sans-serif; color: #111; font-size: 9.5px; }
    .tks-foil .num { font-family: 'Courier New', monospace; font-weight: bold; font-size: 15px; }
    .tks-foil .sm { font-size: 9px; color: #444; }
    .tks-foil .lbl { font-size: 8px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: #555; margin-top: 2.6mm; }
    .tks-foil .line { border-bottom: 1px solid #999; height: 5.5mm; }
    .tks-foil .keep { margin-top: 2.5mm; font-size: 7.5px; letter-spacing: 1px; text-transform: uppercase; color: #777; }
    .tks-perf { flex: 0 0 0; align-self: stretch; margin: -3.5mm 3.5mm -3.5mm 0; border-left: 1px dashed #8A8F98; position: relative; }
    .tks-perf i { position: absolute; left: -2mm; top: 50%; transform: translateY(-50%) rotate(90deg); font-style: normal; font-size: 3.6mm; color: #6B7280; background: #FFFFFF; font-family: 'Segoe UI Symbol', 'DejaVu Sans', sans-serif; }

    /* The printed ticket: fills its 63 mm row, QR and number inside the design. */
    .etkp { width: 100%; height: 100%; border-collapse: separate; border-spacing: 0; table-layout: fixed; border-radius: 10px; overflow: hidden;
        font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Arial, sans-serif; color: #1A1A1A; }
    .etkp td { vertical-align: top; }
    .etkp table { border-collapse: collapse; width: 100%; }
    .etkp-filled { border: 1.5px solid {{ $d['accent_dark'] }}; color: {{ $d['on_accent'] }}; }
    .etkp-light { border: 1.5px solid #CFCAC2; background: #FFFFFF; }
    .etkp-edge { width: 9px; background: {{ $d['accent'] }}; }
    .etkp-main { padding: 9px 12px 0 14px; }
    .etkp-side { width: 36mm; padding: 9px 10px 9px 0; vertical-align: middle !important; text-align: center; }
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
    .etkp-num { font-family: ui-monospace, Menlo, Consolas, 'Courier New', monospace; font-weight: bold; font-size: 12.5px; letter-spacing: .3px; color: {{ $d['accent_dark'] }}; }
@if($d['on_accent'] === '#FFFFFF' && $d['has_background'])
    .etkp-filled .etkp-main, .etkp-filled .etkp-fine { text-shadow: 0 1px 3px rgba(0, 0, 0, .55); }
@endif

    @media print {
        body { background: #FFFFFF; }
        .tks-page { margin: 0; box-shadow: none; }
    }
</style>
