{{--
    Honest export buttons for a report: a real CSV (UTF-8, opens in Excel / Sheets) and a real PDF.
    The shared partials.export-menu labels an HTML table saved as .xls "Excel"; reports do not offer that.

        @include('reports::partials.export', ['route' => 'reports.fees.due.export', 'params' => ['class_id' => $classId]])
--}}
@php($__p = array_filter($params ?? [], fn ($v) => $v !== null && $v !== ''))
<a href="{{ route($route, array_merge($__p, ['format' => 'csv'])) }}" class="btn btn-ghost" title="{{ __('a4.export_csv_hint') }}">
    <i class="fa-solid fa-file-csv" aria-hidden="true"></i>{{ __('a4.export_csv') }}
</a>
<a href="{{ route($route, array_merge($__p, ['format' => 'pdf'])) }}" class="btn btn-ghost" target="_blank" rel="noopener">
    <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('a4.export_pdf') }}
</a>
