@extends('layouts.admin')
@section('title', 'Certificates')

@section('content')
<div class="page-head"><h1>{{ __('ui.certificates') }}</h1></div>

{{-- STEP 1 — pick a template (and class/section for student certificates) --}}
<div class="card">
    <form method="GET" action="{{ route('documents.certificates.index') }}">
        <div class="grid">
            <div>
                <label>{{ __('ui.certificates') }}</label>
                <select name="template_id" onchange="this.form.submit()">
                    <option value="">—</option>
                    @foreach($templates as $t)
                        <option value="{{ $t->id }}" {{ $templateId == $t->id ? 'selected' : '' }}>
                            {{ $t->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            @if($template && $template->holder_type === 'student')
                <div>
                    <label>{{ __('ui.classes') }}</label>
                    <select name="class_id">
                        <option value="">—</option>
                        @foreach($classes as $c)
                            <option value="{{ $c->id }}" {{ $classId == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>{{ __('ui.sections') }}</label>
                    <select name="section_id">
                        <option value="">—</option>
                        @foreach($sections as $sec)
                            <option value="{{ $sec->id }}" {{ $sectionId == $sec->id ? 'selected' : '' }}>{{ $sec->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            @if($template && $template->holder_type !== 'general')
                <div style="align-self:end">
                    {{-- Matches the ID card screen: narrows the list to whoever
                         still needs one, which is the reprint case. --}}
                    <label style="display:flex;gap:.5rem;align-items:center">
                        <input type="checkbox" name="unprinted_only" value="1"
                               onchange="this.form.submit()" {{ $unprintedOnly ? 'checked' : '' }} style="width:auto">
                        <span>{{ __('ui.unprinted_only') }}</span>
                    </label>
                </div>
            @endif

            <div style="align-self:end">
                <button class="btn btn-sm" type="submit">{{ __('ui.generate') }}</button>
            </div>
        </div>
    </form>
</div>

{{-- STEP 2 --}}
@if($template)
    @if($template->holder_type === 'general')
        <div class="card">
            <div class="page-head"><h1>{{ $template->name }}</h1></div>
            <form method="POST" action="{{ route('documents.certificates.generate') }}" target="_blank">
                @csrf
                <input type="hidden" name="template_id" value="{{ $template->id }}">
                <button class="btn btn-sm" type="submit">{{ __('ui.generate_print') }}</button>
                {{-- formaction keeps one form: the same selection, rendered as a real
                     PDF file instead of the print-friendly HTML page. --}}
                <button class="btn btn-sm btn-secondary" type="submit"
                        formaction="{{ route('documents.certificates.generate') }}?format=pdf">{{ __('ui.download_pdf') }}</button>
            </form>
        </div>
    @elseif($template->holder_type === 'staff')
        <div class="card">
            <div class="page-head"><h1>{{ $template->name }}</h1></div>
            <form method="POST" action="{{ route('documents.certificates.generate') }}" target="_blank">
                @csrf
                <input type="hidden" name="template_id" value="{{ $template->id }}">
                @if($staff->isEmpty())
                    <div class="empty">{{ __('ui.no_records') }}</div>
                @else
                    <div class="overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th><input type="checkbox" onclick="this.closest('form').querySelectorAll('input[name=\'holder_ids[]\']').forEach(c=>c.checked=this.checked)"></th>
                                <th>{{ __('ui.name') }}</th>
                                <th>Staff ID</th>
                                <th>{{ __('ui.last_printed') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach($staff as $s)
                            <tr>
                                <td><input type="checkbox" name="holder_ids[]" value="{{ $s->id }}"></td>
                                <td>{{ $s->displayName() }}</td>
                                <td>{{ $s->staff_no }}</td>
                                <td>
                                    @if($printedAt->has($s->id))
                                        {{ $printedAt[$s->id]->generated_at?->format('d M Y') }}
                                    @else
                                        <span class="badge">{{ __('ui.never_printed') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    </div>
                    <div style="margin-top:1rem">
                        <button class="btn btn-sm" type="submit">{{ __('ui.generate_print') }}</button>
                        {{-- formaction keeps one form: the same selection, rendered as a real
                             PDF file instead of the print-friendly HTML page. --}}
                        <button class="btn btn-sm btn-secondary" type="submit"
                                formaction="{{ route('documents.certificates.generate') }}?format=pdf">{{ __('ui.download_pdf') }}</button>
                    </div>
                @endif
            </form>
        </div>
    @else
        <div class="card">
            <div class="page-head"><h1>{{ $template->name }}</h1></div>
            <form method="POST" action="{{ route('documents.certificates.generate') }}" target="_blank">
                @csrf
                <input type="hidden" name="template_id" value="{{ $template->id }}">
                @if($students->isEmpty())
                    <div class="empty">{{ __('ui.no_records') }} — pick a class/section, or none found.</div>
                @else
                    <div class="overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th><input type="checkbox" onclick="this.closest('form').querySelectorAll('input[name=\'holder_ids[]\']').forEach(c=>c.checked=this.checked)"></th>
                                <th>{{ __('ui.name') }}</th>
                                <th>Admission</th>
                                <th>{{ __('ui.last_printed') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach($students as $s)
                            <tr>
                                <td><input type="checkbox" name="holder_ids[]" value="{{ $s->id }}"></td>
                                <td>{{ $s->full_name }}</td>
                                <td>{{ $s->admission_no }}</td>
                                <td>
                                    @if($printedAt->has($s->id))
                                        {{ $printedAt[$s->id]->generated_at?->format('d M Y') }}
                                    @else
                                        <span class="badge">{{ __('ui.never_printed') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    </div>
                    <div style="margin-top:1rem">
                        <button class="btn btn-sm" type="submit">{{ __('ui.generate_print') }}</button>
                        {{-- formaction keeps one form: the same selection, rendered as a real
                             PDF file instead of the print-friendly HTML page. --}}
                        <button class="btn btn-sm btn-secondary" type="submit"
                                formaction="{{ route('documents.certificates.generate') }}?format=pdf">{{ __('ui.download_pdf') }}</button>
                    </div>
                @endif
            </form>
        </div>
    @endif
@else
    <div class="card">
        <div class="empty">{{ __('ui.select_holders') }}</div>
    </div>
@endif

<div class="card">
    <div class="page-head"><h1>{{ __('ui.history') }}</h1></div>
    @if($history->isEmpty())
        <div class="empty">{{ __('ui.no_records') }}</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead><tr><th>{{ __('ui.template') }}</th><th>{{ __('ui.recipients') }}</th><th>{{ __('ui.generated_by') }}</th><th>{{ __('ui.date') }}</th><th></th></tr></thead>
        <tbody>
        @foreach($history as $log)
            <tr>
                <td>{{ optional($log->template)->name ?? '—' }}</td>
                <td><span class="badge">{{ $log->holder_count }}</span></td>
                <td>{{ optional($log->generatedBy)->name ?? '—' }}</td>
                <td>{{ $log->generated_at->format('d M Y, h:i A') }}</td>
                <td class="actions">
                    <a href="{{ route('documents.certificates.replay', $log) }}" target="_blank" class="btn btn-sm btn-ghost">{{ __('ui.view_again') }}</a>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>
@endsection
