@extends('printing::sheets.layout', ['landscape' => false])

@section('sheet-styles')
    .roster td,.roster th{font-size:9pt}
    .roster .w-serial{width:9mm}.roster .w-roll{width:11mm}.roster .w-adm{width:24mm}.roster .w-gender{width:16mm}
    .roster .w-dob{width:24mm}.roster .w-phone{width:28mm}.roster .w-photo{width:14mm}
    .roster .w-name{width:30%}.roster .w-guardian{width:22%}
    .roster td.photo{text-align:center;padding:1px}
    .roster .ph{width:10mm;height:12mm}
    .roster .ph-blank{display:block;width:10mm;height:12mm;border:1px solid #cbd5e1;background:#f1f5f9;color:#64748b;text-align:center;font-size:9pt;line-height:12mm;margin:0 auto}
@endsection

@section('sheet')
@php
    $widths = ['serial' => 'w-serial', 'roll' => 'w-roll', 'admission_no' => 'w-adm', 'gender' => 'w-gender', 'dob' => 'w-dob', 'guardian_phone' => 'w-phone', 'photo' => 'w-photo', 'name' => 'w-name', 'guardian_name' => 'w-guardian'];
    $classLabel = $class?->name;
@endphp
@forelse($groups as $g)
    <div class="page {{ $loop->last ? 'is-last' : '' }}">
        @include('printing::sheets.header', [
            'doc' => __('p2.roster_title'),
            'sub' => __('p2.class_section_line', ['class' => $classLabel, 'section' => $g['section']?->name ?? '—']).' · '.__('p2.students_count', ['n' => count($g['rows'])]),
        ])

        <table class="grid roster">
            <thead>
                <tr>
                    @foreach($columns as $col)
                        <th class="{{ $widths[$col] ?? '' }} {{ in_array($col, ['serial', 'roll', 'photo']) ? 'c' : '' }}">{{ __('p2.col_'.$col) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($g['rows'] as $row)
                    <tr>
                        @foreach($columns as $col)
                            @if($col === 'serial')
                                <td class="c">{{ $loop->parent->iteration }}</td>
                            @elseif($col === 'photo')
                                <td class="photo">
                                    @if($row['photo'])
                                        <img class="ph" src="{{ $row['photo'] }}" alt="">
                                    @else
                                        <span class="ph-blank">{{ \App\Support\School::initial($row['name']) }}</span>
                                    @endif
                                </td>
                            @elseif($col === 'roll')
                                <td class="c">{{ $row['roll'] ?? '—' }}</td>
                            @else
                                <td>{{ $row[$col] ?? '—' }}</td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if($loop->last && $truncated)
            <div class="note">{{ __('p2.truncated_note', ['n' => \Modules\Printing\Services\SheetService::LIST_CAP]) }}</div>
        @endif
    </div>
@empty
    <div class="page is-last">
        @include('printing::sheets.header', ['doc' => __('p2.roster_title'), 'sub' => $classLabel])
        <div class="empty">{{ __('p2.no_students') }}</div>
    </div>
@endforelse
@endsection
