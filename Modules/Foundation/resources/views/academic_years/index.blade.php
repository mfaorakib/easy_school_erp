@extends('layouts.admin')
@section('title', 'Academic Years')

@section('content')
<div class="page-head"><h1>Academic Years</h1>
    @can('settings.manage')
        <a href="{{ route('foundation.academic-years.create') }}" class="btn">+ Add Academic Year</a>
    @endcan
</div>

<div class="card">
    @if($years->isEmpty())
        <div class="empty">No academic years yet.</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead><tr><th>Title</th><th>Year</th><th>Start</th><th>End</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @foreach($years as $year)
            <tr>
                <td><strong>{{ $year->title }}</strong></td>
                <td>{{ $year->year }}</td>
                <td>{{ optional($year->start_date)->format('Y-m-d') }}</td>
                <td>{{ optional($year->end_date)->format('Y-m-d') }}</td>
                <td>
                    @if($year->is_active)
                        <span class="badge" style="color:var(--success)">Active</span>
                    @else
                        <span class="badge">Inactive</span>
                    @endif
                    @unless(in_array($year->id, $withStructure, true))
                        <span class="badge badge-muted" title="No classes in this session yet">No classes</span>
                    @endunless
                </td>
                <td class="actions">
                    @can('settings.manage')
                        @unless($year->is_active)
                            <form method="POST" action="{{ route('foundation.academic-years.activate', $year) }}"
                                  onsubmit="return confirm('Switch the whole school to {{ $year->title }} now? Every year-scoped screen (classes, attendance, exams, fees) will start reading/writing here immediately for every user.')">
                                @csrf
                                <button class="btn btn-sm">Activate</button>
                            </form>
                        @endunless
                        @unless(in_array($year->id, $withStructure, true) || count($withStructure) === 0)
                            <form method="POST" action="{{ route('foundation.academic-years.copy-structure', $year) }}"
                                  style="display:inline-flex;gap:.35rem;align-items:center"
                                  onsubmit="return confirm('Copy classes, sections, subjects, grade scale, exam types and rooms into {{ $year->title }}?')">
                                @csrf
                                <select name="from_year_id" style="width:auto">
                                    @foreach($years as $source)
                                        @if(in_array($source->id, $withStructure, true))
                                            <option value="{{ $source->id }}">{{ $source->title }}</option>
                                        @endif
                                    @endforeach
                                </select>
                                <button class="btn btn-sm btn-ghost">Copy structure</button>
                            </form>
                        @endunless
                    @endcan
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>
@endsection
