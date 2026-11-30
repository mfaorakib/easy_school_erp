<?php

namespace App\Support;

use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Turns a list page's data (the same headers/rows the Blade table already
 * shows, minus pagination) into a downloadable CSV, Excel, or PDF — one
 * shared implementation instead of a bespoke exporter per module. A
 * controller's own export() action stays a few lines: run the SAME query the
 * index() action uses (without ->paginate()), map it to
 * [header => value, ...] rows, and hand it to whichever of these three
 * matches the requested format.
 */
class TableExporter
{
    /**
     * @param  string  $title  Shown as the PDF's heading and used to derive the download filename.
     * @param  string[]  $headers  Column labels, in display order.
     * @param  array<int, array<int, scalar|null>>  $rows  Each row's cells, in the SAME order as $headers.
     */
    public function csv(string $title, array $headers, array $rows): StreamedResponse
    {
        $filename = $this->slug($title).'.csv';

        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so Excel opens Bengali/Arabic text correctly instead of mangling it.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map([$this, 'safeCell'], $headers));
            foreach ($rows as $row) {
                fputcsv($out, array_map([$this, 'safeCell'], $row));
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * A real spreadsheet app opens this natively — Excel/LibreOffice/Sheets
     * all recognise the HTML-table-as-.xls trick, so no Excel-writing
     * library is needed for a plain header+rows export like this.
     */
    public function excel(string $title, array $headers, array $rows): Response
    {
        $filename = $this->slug($title).'.xls';

        $html = '<html><head><meta charset="UTF-8"></head><body><table border="1"><thead><tr>';
        foreach ($headers as $h) {
            $html .= '<th>'.e($this->safeCell($h)).'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $cell) {
                $html .= '<td>'.e($this->safeCell($cell)).'</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table></body></html>';

        return response($html, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * A real PDF of the same table the HTML export view renders.
     *
     * This used to return print-friendly HTML instead, because the project's
     * dompdf mangles Bengali conjuncts into "???". Now that mPDF is available
     * (see App\Support\BanglaPdf) a genuine file can be produced, which is what
     * "Export PDF" implies — one that can be attached to an email.
     *
     * Falls back to the HTML view if PDF generation fails for any reason, so an
     * export button can never turn into a 500 on a report a school needs.
     */
    public function pdf(string $title, array $headers, array $rows): Response
    {
        $view = view('layouts.export-pdf', [
            'title' => $title,
            'headers' => $headers,
            'rows' => $rows,
        ]);

        try {
            // Wide tables (a tabulation sheet, a fee register) read far better
            // across the page than down it.
            $orientation = count($headers) > 6 ? 'L' : 'P';

            return response(
                BanglaPdf::raw($view->render(), 'A4', $orientation),
                200,
                [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="'.$this->slug($title).'.pdf"',
                ],
            );
        } catch (\Throwable $e) {
            report($e);

            return response($view);
        }
    }

    private function slug(string $title): string
    {
        return Str::slug($title) ?: 'export';
    }

    /**
     * A cell as text that a spreadsheet will show but never run.
     *
     * Excel and LibreOffice treat a cell starting with = + - @ (or a tab/CR) as a
     * formula, so a student name, group or note typed as `=HYPERLINK(...)` would
     * execute on whoever opens the export. A leading apostrophe makes it plain text.
     * Real numbers (a negative balance, "+880...") are left alone.
     */
    private function safeCell(mixed $cell): string
    {
        $text = (string) ($cell ?? '');

        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', '	', ''], true) && ! is_numeric($text)) {
            return "'".$text;
        }

        return $text;
    }
}
