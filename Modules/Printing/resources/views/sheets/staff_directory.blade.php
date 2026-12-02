@extends('printing::sheets.layout', ['landscape' => false])

@section('sheet-styles')
    .dir td,.dir th{font-size:9.5pt}
    .dir .w-sl{width:10mm}.dir .w-no{width:22mm}.dir .w-ph{width:30mm}.dir .w-dt{width:26mm}
@endsection

@section('sheet')
@php
    $scope = collect([$department, $designation])->filter()->implode(' · ');
@endphp
<div class="page is-last">
    @include('printing::sheets.header', [
        'doc' => __('p2.staff_directory_title'),
        'sub' => ($scope !== '' ? $scope : __('p2.all_staff')).' · '.__('p2.staff_count', ['n' => $rows->count()]),
    ])

    @if($truncated)
        <div class="note">{{ __('p2.truncated_note', ['n' => \Modules\Printing\Services\SheetService::LIST_CAP]) }}</div>
    @endif

    <table class="grid dir">
        <thead>
            <tr>
                <th class="w-sl c">{{ __('p2.col_serial') }}</th>
                <th class="w-no">{{ __('p2.staff_no') }}</th>
                <th>{{ __('p2.col_name') }}</th>
                <th>{{ __('p2.designation') }}</th>
                <th>{{ __('p2.department') }}</th>
                <th class="w-ph">{{ __('p2.phone') }}</th>
                <th class="w-dt">{{ __('p2.joining_date') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $s)
                <tr>
                    <td class="c">{{ $loop->iteration }}</td>
                    <td>{{ $s->staff_no ?: '—' }}</td>
                    <td>{{ $s->displayName() }}</td>
                    <td>{{ $s->designation?->title ?? '—' }}</td>
                    <td>{{ $s->department?->name ?? '—' }}</td>
                    <td>{{ $s->mobile ?: '—' }}</td>
                    <td>{{ \Modules\Printing\Services\SheetService::fmtDate($s->date_of_joining) ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">{{ __('p2.no_staff') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
