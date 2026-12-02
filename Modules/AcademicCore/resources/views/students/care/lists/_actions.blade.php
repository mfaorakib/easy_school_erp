{{--
    View / Edit / Delete (Restore / Delete forever in the Trash) of one care record, each shown only when the
    user may do it. $r = the record, $kind = route segment. Edit and delete come back to this very list.
--}}
@php
    $access = \Modules\AcademicCore\Support\CareAccess::class;
    $back = request()->getRequestUri();
    $nested = fn (string $action) => route('academic.students.care.'.$kind.'.'.$action, ['student' => $r->student_id, 'record' => $r->id, 'return' => $back]);
    $canDelete = $access::can('delete', $kind);
@endphp
<x-ui.row-actions
    :view="$access::view() ? $nested('show') : null"
    :edit="$access::can('edit', $kind) ? $nested('edit') : null"
    :delete="$canDelete ? $nested('destroy') : null"
    :restore="$canDelete ? route('academic.care.'.$kind.'.restore', $r->id) : null"
    :force="$canDelete ? route('academic.care.'.$kind.'.force', $r->id) : null"
    :trashed="$r->trashed()" :name="$r->careLabel()" />
