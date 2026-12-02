<div class="widget">
  <div class="widget-title"><span>{{ __('ui.my_tasks') }}</span></div>
  {{-- Inline "add" row: form components, laid out as one line. --}}
  <form method="POST" action="{{ route('dashboard.todos.store') }}" class="todo-add es-form">
    @csrf
    <x-form.input name="title" :aria-label="__('ui.add_task')" maxlength="255" required :placeholder="__('ui.add_task')" />
    <button class="btn" type="submit" aria-label="{{ __('ui.add_task') }}"><i class="fa-solid fa-plus" aria-hidden="true"></i></button>
  </form>
  <ul class="todo-list">
    @forelse($todos as $todo)
      <li class="{{ $todo->is_done ? 'done' : '' }}">
        <form method="POST" action="{{ route('dashboard.todos.toggle', $todo) }}" class="todo-toggle es-form">
          @csrf
          <x-form.checkbox :name="'done_'.$todo->id" :label="$todo->title" :checked="$todo->is_done" :unchecked="null" :id="'todo-'.$todo->id" onchange="this.form.submit()" />
        </form>
        <form method="POST" action="{{ route('dashboard.todos.destroy', $todo) }}" data-confirm="{{ __('a11.confirm_delete_task') }}" data-confirm-ok="{{ __('ui.delete') }}">
          @csrf @method('DELETE')
          <button class="ui-act is-delete" type="submit" title="{{ __('ui.delete') }}" aria-label="{{ __('ui.delete') }}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
        </form>
      </li>
    @empty
      <li class="dash-empty">{{ __('ui.no_tasks') }}</li>
    @endforelse
  </ul>
</div>
