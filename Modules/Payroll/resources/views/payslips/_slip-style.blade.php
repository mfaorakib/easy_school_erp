{{-- The payslip's look: shared by the single payslip page and the bulk print page (and its PDF).
     Plain tables + explicit sizes on purpose: the PDF engine does not inherit font-size into tables or understand flex/grid. --}}
<style>
    .slip{background:#fff;color:#0f172a;border:1px solid #cbd5e1;border-top:4px solid #4f46e5;padding:16px 20px;font-size:.85rem;max-width:190mm;margin:0 auto 1rem}
    .slip table{width:100%;border-collapse:collapse}
    .slip th,.slip td{font-size:.85rem;text-align:left}
    [dir="rtl"] .slip th,[dir="rtl"] .slip td{text-align:right}
    .slip-head td{vertical-align:top;padding:0 0 10px;border-bottom:2px solid #4f46e5}
    .slip-school{font-size:1.2rem;font-weight:bold}
    .slip-sub{color:#64748b;font-size:.85rem}
    .slip-head td.slip-period{width:30%;text-align:right}
    [dir="rtl"] .slip-head td.slip-period{text-align:left}
    .slip-period span{color:#64748b;font-size:.75rem}
    .slip-who{margin:8px 0 12px}
    .slip-who th{width:17%;padding:5px 6px;color:#475569;font-size:.78rem;font-weight:normal}
    .slip-who td{width:33%;padding:5px 6px;font-weight:bold}
    .slip-col{width:50%;vertical-align:top;padding:0 4px}
    .slip-lines th,.slip-lines td{padding:5px 8px;border-bottom:1px solid #e5e7eb}
    .slip-lines thead th{background:#f8fafc;color:#475569;font-size:.74rem;text-transform:uppercase}
    .slip-lines tfoot th{border-top:1.5px solid #475569;border-bottom:0;font-weight:bold}
    .slip .slip-lines .num,.slip .slip-totals td{text-align:right}
    [dir="rtl"] .slip .slip-lines .num,[dir="rtl"] .slip .slip-totals td{text-align:left}
    .slip-totals{margin-top:12px}
    .slip-totals th,.slip-totals td{padding:6px 10px;border:1px solid #e5e7eb}
    .slip-totals th{background:#f8fafc;color:#475569;font-weight:normal}
    .slip-totals td{font-weight:bold}
    .slip-totals .is-net{background:#eef2ff;font-size:1rem;font-weight:bold}
    .slip-status{margin-top:10px;color:#334155}
    .slip-status b{color:#0f172a}
    .slip-note{margin-top:4px;font-size:.82rem;color:#475569}
    .slip-sign{margin-top:34px}
    .slip-sign td{width:50%;padding:0 12px;text-align:center;vertical-align:bottom}
    .slip-signline{width:70%;margin:0 auto;border-top:1.5px solid #475569;padding-top:5px;font-size:.8rem;color:#475569;text-align:center}
    .slip-foot{margin-top:12px;text-align:center;font-size:.72rem;color:#94a3b8}
</style>
