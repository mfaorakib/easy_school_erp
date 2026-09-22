{{--
    Academic-session picker, shared by every accounting page.

    Filters on academic_year_id, which is stamped when a row is created — not
    on transaction_date. A school session is not a slice of the calendar, so
    last session's fees collected in January still belong to last session, and
    a date range would file them under the wrong year.

    Picking a session changes only the page being viewed; it never touches the
    school's system-wide active year, so one accountant reviewing last session
    cannot alter what anyone else sees.

    Expects: $years, $yearId, and $route (the route name to submit to).
    Optional: $extra — hidden fields to preserve (e.g. ['type' => $type]).
--}}
<form method="GET" action="{{ route($route) }}" class="year-filter" style="display:flex;align-items:end;gap:.75rem;flex-wrap:wrap">
    @foreach($extra ?? [] as $name => $value)
        @if($value !== null && $value !== '')
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endif
    @endforeach

    <div>
        <label style="margin:0">Academic Year</label>
        <select name="academic_year_id" onchange="this.form.submit()" style="width:auto">
            <option value="all" {{ $yearId === null ? 'selected' : '' }}>{{ __('ui.all') }}</option>
            @foreach($years as $ay)
                <option value="{{ $ay->id }}" {{ $yearId == $ay->id ? 'selected' : '' }}>
                    {{ $ay->title }}{{ $ay->is_active ? ' — '.__('ui.active') : '' }}
                </option>
            @endforeach
        </select>
    </div>

    <noscript><button class="btn btn-sm" type="submit">{{ __('ui.generate') }}</button></noscript>
</form>
