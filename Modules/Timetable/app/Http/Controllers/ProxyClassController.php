<?php

namespace Modules\Timetable\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Access\Models\ActivityLog;
use Modules\Access\Support\ActivityLogger;
use Modules\HumanResource\Models\Staff;
use Modules\Timetable\Models\ProxyClass;
use Modules\Timetable\Services\ProxyService;
use Modules\Timetable\Support\ProxyListFilter;

/**
 * The proxy log: every proxy class ever recorded, with filters, a Trash tab (restore, delete
 * forever, bulk), cancel, "mark as taken" and exports.
 *
 * Cancel and Delete are different things: a cancelled proxy stays in the log (the class was NOT
 * covered by that teacher after all); a deleted one goes to the Trash.
 */
class ProxyClassController extends Controller implements HasMiddleware
{
    use ManagesTrash {
        restore as protected restoreFromTrash;
    }

    private const EXPORT_CAP = 5000;

    public static function middleware(): array
    {
        return [
            // `taken` is open to anyone who can see the log: the controller lets the admin or the substitute teacher of that row through.
            new Middleware('permission:timetable.view', only: ['index', 'show', 'export', 'taken']),
            new Middleware('permission:timetable.edit', only: ['edit', 'update', 'cancel']),
            new Middleware('permission:timetable.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly ProxyService $proxies) {}

    protected function trashModel(): string
    {
        return ProxyClass::class;
    }

    protected function trashName(Model $model): string
    {
        return ($model->date?->format('d M Y') ?? '#'.$model->getKey()).' · '.$model->slotLabel();
    }

    public function index(Request $request)
    {
        $proxies = $this->scopeTrash(ProxyClass::query(), $request)
            ->with(ProxyClass::LIST_WITH)
            ->tap(fn ($q) => ProxyListFilter::apply($q, $request))
            ->orderByDesc('date')->orderBy('class_period_id')->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $staffIds = ProxyClass::withTrashed()->distinct()->pluck('absent_teacher_id')
            ->merge(ProxyClass::withTrashed()->distinct()->pluck('substitute_teacher_id'))->filter()->unique();

        return view('timetable::proxy.index', [
            'proxies' => $proxies,
            'teachers' => Staff::withTrashed()->with('user:id,name')->whereIn('id', $staffIds)->get()
                ->sortBy(fn ($s) => mb_strtolower($s->displayName()))->mapWithKeys(fn ($s) => [$s->id => $s->displayName()]),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'statuses' => collect(ProxyClass::STATUSES)->mapWithKeys(fn ($s) => [$s => __('p6.status_'.$s)])->all(),
            'reasons' => $this->reasonOptions(),
            'staffId' => $this->proxies->staffIdFor($request->user()),
        ]);
    }

    public function show(ProxyClass $proxy)
    {
        $proxy->load([...ProxyClass::LIST_WITH, 'recorder:id,name', 'entry']);

        return view('timetable::proxy.show', [
            'proxy' => $proxy,
            'logs' => ActivityLog::query()->where('subject_type', $proxy->getMorphClass())->where('subject_id', $proxy->getKey())
                ->latest('id')->limit(30)->get(),
            'canTake' => $this->proxies->canMarkTaken(request()->user(), $proxy),
        ]);
    }

    public function edit(ProxyClass $proxy)
    {
        $free = $this->proxies->freeTeachers($proxy->date->toDateString(), (int) $proxy->class_period_id, (int) $proxy->id);

        $options = $free->reject(fn ($s) => (int) $s->id === (int) $proxy->absent_teacher_id)
            ->mapWithKeys(fn ($s) => [$s->id => $s->displayName()]);
        $current = $proxy->substituteTeacher;
        if ($current && ! $options->has($current->id)) {
            $options->put($current->id, $current->displayName());
        }

        return view('timetable::proxy.form', [
            'proxy' => $proxy->load(ProxyClass::LIST_WITH),
            'options' => $options->sort()->all(),
            'reasons' => $this->reasonOptions(),
        ]);
    }

    public function update(Request $request, ProxyClass $proxy)
    {
        $data = $request->validate([
            'substitute_teacher_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', Rule::in(ProxyClass::REASONS)],
            'notes' => ['nullable', 'string', 'max:'.ProxyService::NOTES_MAX],
        ], [], [
            'substitute_teacher_id' => __('p6.substitute'),
            'reason' => __('p6.reason'),
            'notes' => __('p6.notes'),
        ]);

        $this->proxies->update($proxy, $data);

        return redirect()->route('timetable.proxy.show', $proxy)->with('status', __('p6.saved'));
    }

    /** Called off: the class was not covered by this teacher after all. The record stays in the log. */
    public function cancel(ProxyClass $proxy): RedirectResponse
    {
        $this->proxies->cancel($proxy);

        return back()->with('status', __('p6.cancelled_ok'));
    }

    /** The substitute took the class. The admin, or the substitute teacher of that row. */
    public function taken(Request $request, ProxyClass $proxy): RedirectResponse
    {
        abort_unless($this->proxies->canMarkTaken($request->user(), $proxy), 403);

        try {
            $this->proxies->markTaken($proxy);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('status', __('p6.taken_ok'));
    }

    public function destroy(ProxyClass $proxy): RedirectResponse
    {
        $proxy->delete();

        return back()->with('status', __('kit.trashed', ['name' => $this->trashName($proxy)]));
    }

    /** A proxy cannot come back if another one now covers the same class and period on that date. */
    public function restore(Request $request, $id): RedirectResponse
    {
        $wasTrashed = (bool) $this->trashQuery()->find($id)?->trashed();

        try {
            $response = $this->restoreFromTrash($request, $id);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        // The activity log records a restore (the model events only cover create / update / delete).
        if ($wasTrashed && ($model = $this->trashQuery()->find($id))) {
            ActivityLogger::log('proxy_class.restored', 'Restored proxy class "'.$model->activityLabelForLog().'".', $model);
        }

        return $response;
    }

    public function export(Request $request, string $format, TableExporter $exporter)
    {
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        $rows = $this->scopeTrash(ProxyClass::query(), $request)
            ->with(ProxyClass::LIST_WITH)
            ->tap(fn ($q) => ProxyListFilter::apply($q, $request))
            ->orderByDesc('date')->orderBy('class_period_id')->orderByDesc('id')
            ->limit(self::EXPORT_CAP)
            ->get();

        $headers = [
            __('ui.date'), __('ui.class'), __('ui.section'), __('ui.period'), __('ui.subject'),
            __('p6.absent_teacher'), __('p6.substitute'), __('p6.reason'), __('ui.status'), __('p6.taken_at'), __('ui.notes'),
        ];

        $data = $rows->map(fn (ProxyClass $p) => [
            $p->date?->format('Y-m-d'),
            $p->schoolClass?->name ?? '—',
            $p->section?->name ?? '—',
            $p->period ? $p->period->name.' ('.$p->period->timeLabel().')' : '—',
            $p->subject?->name ?? '—',
            $p->absentTeacher?->displayName() ?? '—',
            $p->substituteTeacher?->displayName() ?? '—',
            __('p6.reason_'.$p->reason),
            __('p6.status_'.$p->status),
            $p->taken_at?->format('Y-m-d H:i') ?? '—',
            $p->notes ?? '',
        ])->all();

        return $exporter->{$format}(__('p6.proxy_classes'), $headers, $data);
    }

    /** @return array<string, string> */
    private function reasonOptions(): array
    {
        return collect(ProxyClass::REASONS)->mapWithKeys(fn ($r) => [$r => __('p6.reason_'.$r)])->all();
    }
}
