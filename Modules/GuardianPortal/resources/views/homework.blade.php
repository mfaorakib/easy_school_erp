@extends('guardianportal::layouts.portal')

@section('title', __('ui.homework'))

@section('content')
    @use('Modules\GuardianPortal\Support\PortalFormat', 'F')

    <x-gp::page-header :title="__('ui.homework')" :subtitle="$student->full_name"
                       :back="route('portal.children.show', $student->id)" :back-label="$student->full_name"/>

    @if($homework->isEmpty())
        <x-gp::card>
            <x-gp::empty-state icon="book-open" :text="__('ui.no_records')"/>
        </x-gp::card>
    @else
        <x-gp::table>
            <x-slot:head>
                <th>{{ __('ui.homework') }}</th>
                <th>{{ __('ui.subject') }}</th>
                <th>{{ __('ui.teacher') }}</th>
                <th>{{ __('ui.date') }}</th>
                <th>{{ __('ui.submit_by') }}</th>
                <th>{{ __('ui.status') }}</th>
            </x-slot:head>
            @foreach($homework as $hw)
                @php $mine = $marked->get($hw->id); @endphp
                <tr>
                    <td data-primary>
                        <strong>{{ $hw->title }}</strong>
                        @if($hw->description)
                            <div class="list-sub" style="font-weight:400">{{ $hw->description }}</div>
                        @endif
                    </td>
                    <td data-label="{{ __('ui.subject') }}">{{ $hw->subject?->name ?? '—' }}</td>
                    <td data-label="{{ __('ui.teacher') }}">{{ $hw->teacher?->displayName() ?? '—' }}</td>
                    <td data-label="{{ __('ui.date') }}">{{ F::date($hw->homework_date) }}</td>
                    <td data-label="{{ __('ui.submit_by') }}" class="strong">{{ F::date($hw->submission_date) }}</td>
                    <td data-label="{{ __('ui.status') }}">
                        @if($mine && $mine->is_complete)
                            <x-gp::badge tone="success" :dot="true">{{ __('ui.complete') }}</x-gp::badge>
                            @if($hw->evaluation_marks && $mine->obtained_marks !== null)
                                <div class="num" style="margin-top:.3rem">{{ __('ui.marks') }}: {{ (float) $mine->obtained_marks }} / {{ (float) $hw->evaluation_marks }}</div>
                            @endif
                            @if($mine->comment)
                                <div class="list-sub">{{ $mine->comment }}</div>
                            @endif
                        @else
                            <x-gp::badge tone="warning" :dot="true">{{ __('ui.pending') }}</x-gp::badge>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-gp::table>
        <x-gp::pagination :paginator="$homework"/>
    @endif
@endsection
