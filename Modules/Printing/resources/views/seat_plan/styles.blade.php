    @page{size:A4;margin:12mm}
    .seatp{background:#fff;max-width:800px;margin:24px auto;padding:24px 28px;box-shadow:0 14px 36px -18px rgba(2,6,23,.35);
        border:1px solid #e5e7eb;page-break-after:always}
    /* mPDF has no :last-child, so the final sheet is also marked server-side with .is-last --
       without it every generated PDF ends on a blank page. */
    .seatp:last-child{page-break-after:auto}
    .seatp.is-last{page-break-after:auto}
    .seatp table.hd{width:100%;border-collapse:collapse;border-bottom:2px solid #4f46e5;margin-bottom:16px}
    .seatp table.hd td{padding:0 0 12px;vertical-align:top;border:0}
    .seatp .school{font-size:1.15rem;font-weight:800;color:#1e293b;margin-bottom:2px}
    .seatp h2{margin:0;font-size:1.1rem;color:#475569}
    .seatp .tbl{overflow-x:auto}
    .seatp td.r{text-align:end;font-size:.9rem;color:#475569;font-weight:700;white-space:nowrap}
    .seatp table.grid{width:100%;border-collapse:collapse;font-size:.9rem}
    .seatp table.grid th,.seatp table.grid td{border:1px solid #cbd5e1;padding:.5rem .6rem;text-align:center}
    .seatp table.grid th{background:#eef2ff;color:#3730a3;font-size:.76rem;text-transform:uppercase;letter-spacing:.03em}
    .seatp table.grid th.name,.seatp table.grid td.name{text-align:start}
    .seatp table.grid td.name{font-weight:600}
    @media print{ .seatp{box-shadow:none;border:0;margin:0 auto;max-width:none} }
