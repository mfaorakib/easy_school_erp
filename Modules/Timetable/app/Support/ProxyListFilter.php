<?php

namespace Modules\Timetable\Support;

use App\Core\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Timetable\Models\ProxyClass;

/**
 * The filters of the proxy log, shared by the list page and its CSV / Excel / PDF export so an
 * export always holds exactly the rows the screen shows.
 */
class ProxyListFilter
{
    /** Query-string keys that make up a filter (also what the export links carry). */
    public const KEYS = ['q', 'from', 'to', 'absent_id', 'substitute_id', 'class_id', 'section_id', 'status', 'reason'];

    public static function apply(Builder $query, Request $request): Builder
    {
        $from = self::date($request->query('from'));
        $to = self::date($request->query('to'));
        $status = $request->query('status');
        $reason = $request->query('reason');

        $query
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('date', '<=', $to))
            ->when(self::id($request, 'absent_id'), fn ($q, $id) => $q->where('absent_teacher_id', $id))
            ->when(self::id($request, 'substitute_id'), fn ($q, $id) => $q->where('substitute_teacher_id', $id))
            ->when(self::id($request, 'class_id'), fn ($q, $id) => $q->where('class_id', $id))
            ->when(self::id($request, 'section_id'), fn ($q, $id) => $q->where('section_id', $id))
            ->when(is_string($status) && in_array($status, ProxyClass::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when(is_string($reason) && in_array($reason, ProxyClass::REASONS, true), fn ($q) => $q->where('reason', $reason));

        return TableQuery::search($query, $request, [
            'notes', 'absentTeacher.full_name', 'substituteTeacher.full_name', 'schoolClass.name', 'section.name', 'subject.name',
        ]);
    }

    /** A malformed date filter is ignored instead of reaching the query. */
    public static function date(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : null;
    }

    private static function id(Request $request, string $key): ?int
    {
        $value = $request->query($key);

        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }
}
