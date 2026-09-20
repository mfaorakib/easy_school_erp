@extends('layouts.admin')
@section('title', __('ui.board_settings'))

@section('content')
<div class="page-head"><h1>{{ __('ui.board_settings') }}</h1></div>

<div class="card form-full">
    <p style="color:#64748b;margin-top:0">{{ __('ui.board_settings_hint') }}</p>
    <form method="POST" action="{{ route('settings.board.update') }}">
        @csrf @method('PUT')
        <div class="grid">
            <div><label>{{ __('ui.eiin') }}</label>
                <input name="eiin" type="text" inputmode="numeric" maxlength="10" placeholder="123456" value="{{ old('eiin', data_get($s, 'eiin')) }}">
                @error('eiin')<span class="error">{{ $message }}</span>@enderror
            </div>
            <div><label>{{ __('ui.board') }}</label>
                <select name="board">
                    <option value="">—</option>
                    @foreach($boards as $b)
                        <option value="{{ $b }}" {{ old('board', data_get($s, 'board')) === $b ? 'selected' : '' }}>
                            {{ __('ui.board_'.$b) }}
                        </option>
                    @endforeach
                </select>
                @error('board')<span class="error">{{ $message }}</span>@enderror
            </div>
            <div><label>{{ __('ui.school_code') }}</label>
                <input name="school_code" type="text" maxlength="20" value="{{ old('school_code', data_get($s, 'school_code')) }}">
                @error('school_code')<span class="error">{{ $message }}</span>@enderror
            </div>
            <div><label>{{ __('ui.centre_name') }}</label>
                <input name="centre_name" type="text" maxlength="150" value="{{ old('centre_name', data_get($s, 'centre_name')) }}">
                @error('centre_name')<span class="error">{{ $message }}</span>@enderror
            </div>
            <div><label>{{ __('ui.centre_code') }}</label>
                <input name="centre_code" type="text" maxlength="20" value="{{ old('centre_code', data_get($s, 'centre_code')) }}">
                @error('centre_code')<span class="error">{{ $message }}</span>@enderror
            </div>
            <div><label>{{ __('ui.registration_prefix') }}</label>
                <input name="registration_prefix" type="text" maxlength="20" value="{{ old('registration_prefix', data_get($s, 'registration_prefix')) }}">
                @error('registration_prefix')<span class="error">{{ $message }}</span>@enderror
            </div>
        </div>
        <div style="margin-top:1.25rem"><button class="btn">{{ __('ui.save_settings') }}</button></div>
    </form>
</div>
@endsection
