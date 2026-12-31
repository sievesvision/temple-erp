{{-- Styles for partials/ticket-thermal (80 mm receipt printer). Goes inside a <style>. --}}
    .tk { width: 72mm; margin: 0 auto; padding: 3mm 0 4mm; border-bottom: 1px dashed #000; text-align: center; page-break-after: always; }
    .tk:last-child { page-break-after: auto; }
    .tk .logo { max-height: 14mm; max-width: 40mm; margin-bottom: 1mm; }
    .tk .ev { font-weight: bold; font-size: 15px; line-height: 1.2; }
    .tk .sm { font-size: 11px; line-height: 1.35; }
    .tk .lbl { font-size: 9px; letter-spacing: 1px; text-transform: uppercase; margin-top: 2mm; }
    .tk .num { font-family: 'Courier New', monospace; font-weight: bold; font-size: 20px; letter-spacing: .5px; }
    .tk .ty { font-weight: bold; font-size: 14px; margin-top: 1mm; }
    .tk .qr { width: 46mm; height: 46mm; }
