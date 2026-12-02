{{--
    Reusable "Export" dropdown for a list page — three links to the SAME
    named route with a different {format} segment, so every module's own
    export() controller action (see App\Support\TableExporter) just needs
    a route named per this convention. $route: the export route's name.
    $params: extra route params to carry alongside {format} (e.g. filters
    the index page currently has applied), merged in automatically.
--}}
@php($__params = $params ?? [])
<div class="user-menu" style="display:inline-block">
    <button type="button" class="btn btn-ghost es-export-toggle" aria-haspopup="true" aria-expanded="false">
        <i class="fa-solid fa-download" aria-hidden="true"></i> {{ __('ui.export') }}
        <i class="fa-solid fa-chevron-down user-menu-caret" aria-hidden="true"></i>
    </button>
    <div class="user-menu-panel es-export-panel">
        <a href="{{ route($route, array_merge($__params, ['format' => 'csv'])) }}" class="user-menu-item">
            <i class="fa-solid fa-file-csv" aria-hidden="true"></i> CSV
        </a>
        <a href="{{ route($route, array_merge($__params, ['format' => 'excel'])) }}" class="user-menu-item">
            <i class="fa-solid fa-file-excel" aria-hidden="true"></i> {{ __('ui.export_spreadsheet') }}
        </a>
        <a href="{{ route($route, array_merge($__params, ['format' => 'pdf'])) }}" class="user-menu-item">
            <i class="fa-solid fa-file-pdf" aria-hidden="true"></i> PDF
        </a>
    </div>
</div>
