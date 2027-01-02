{{-- A4 sheets holding 4 tickets each, with dashed cut lines. Used by the counter print
     (designed tickets) and paper books. Include after ticket-card-styles. --}}
<style>
    @page { size: A4; margin: 0; }
    html, body { margin: 0; }
    body { background: #E5E7EB; --etk-page: #FFFFFF; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .tks-page { width: 210mm; height: 296mm; margin: 6mm auto; background: #FFFFFF; position: relative; box-sizing: border-box;
        padding: 8.5mm 8mm; overflow: hidden; box-shadow: 0 2px 12px rgba(0, 0, 0, .15); break-after: page; page-break-after: always; }
    .tks-page:last-of-type { break-after: auto; page-break-after: auto; }
    .tks-slot { height: 70mm; box-sizing: border-box; padding: 3.5mm 3mm; display: flex; align-items: center; }
    .tks-fit { flex: 1 1 auto; min-width: 0; height: 100%; display: flex; align-items: center; justify-content: center; overflow: hidden; }
    .tks-fit > .etk-wrap { flex: 0 0 auto; width: 100%; max-width: none; margin: 0; }
    .tks-fit > .etk-wrap .etk { margin: 0; box-shadow: none; }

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

    /* Smaller type so every template fits a 70 mm row. */
    .tks-page .etk .etk-qr-img { width: 104px; height: 104px; }
    .tks-page .etk .etk-title { font-size: 18px; margin-top: 5px; }
    .tks-page .etk .etk-logo { height: 32px; }
    .tks-page .etk .etk-gap { height: 7px; }
    .tks-page .etk-classic .etk-main { padding: 10px 14px 9px; }
    .tks-page .etk-classic .etk-stub { padding: 9px 8px 8px; }
    .tks-page .etk-banner .etk-band { padding: 9px 14px; }
    .tks-page .etk-banner .etk-body { padding: 8px 14px 4px; }
    .tks-page .etk-banner .etk-qr { padding: 6px 10px 4px; }
    .tks-page .etk-banner .etk-foot { padding: 5px 14px; }
    .tks-page .etk-minimal .etk-body { padding: 9px 14px 8px; }
    .tks-page .etk-minimal .etk-qr { padding: 9px 8px 6px; }

    @media print {
        body { background: #FFFFFF; }
        .tks-page { margin: 0; box-shadow: none; }
    }
</style>
