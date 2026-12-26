{{-- Everything a printed page needs: it is loaded from memory and can fetch nothing. --}}
<style>
    @page { size: 80mm auto; margin: 0; }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { width: 72mm; margin: 0 auto; padding: 2mm 0 6mm; color: #000; background: #fff;
        font: 12px/1.35 'Segoe UI', 'Nirmala UI', Arial, sans-serif; overflow-wrap: break-word; }
    .c { text-align: center; }
    hr { border: 0; border-top: 1px dashed #000; margin: 2mm 0; }
    h1 { font-size: 19px; }
    h2 { font-size: 13px; text-transform: uppercase; }
    .stamp { font-size: 22px; font-weight: 800; border: 2px solid #000; margin: 2mm 0; }
    table { width: 100%; border-collapse: collapse; }
    th, td { text-align: left; vertical-align: top; padding: 0.6mm 0; }
    .num { text-align: right; white-space: nowrap; padding-left: 2mm; }
    small { display: block; font-size: 10px; }
    .total td { font-size: 18px; font-weight: 800; }
    .kitchen { font-size: 26px; font-weight: 800; }
    .place { font-size: 20px; font-weight: 700; }
    .items { list-style: none; font-size: 20px; font-weight: 700; }
    .items li { padding: 0.8mm 0; }
    .note { font-size: 17px; }
</style>
