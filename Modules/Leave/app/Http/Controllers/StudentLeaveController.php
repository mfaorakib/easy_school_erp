<?php

namespace Modules\Leave\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\StudentLeaveApplication;
use Modules\Leave\Services\StudentLeaveService;

/**
 * Admin side of student leave/absence requests. Guardians and students file them from
 * the portal; here the school reviews, corrects and tidies them. There is no separate
 * leave "delete" permission, so every action here rides on `leave.approve`.
 */
class StudentLeaveController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [new Middleware('permission:leave.approve')];
    }

    protected function trashModel(): string
    {
        return StudentLeaveApplication::class;
    }

    protected function trashName(Model $model): string
    {
        return $model->activityLabel();
    }

    public function index(Request $request)
    {
        $status = $request->query('status');

        $applications = $this->scopeTrash(StudentLeaveApplication::query()->with(['student', 'type']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['student.full_name', 'student.admission_no', 'type.name', 'reason']))
            ->when(in_array($status, ['pending', 'approved', 'rejected'], true), fn ($q) => $q->where('status', $status))
            ->orderByRaw("status = 'pending' desc")
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('leave::student-leave.index', compact('applications'));
    }

    public function show(StudentLeaveApplication $application)
    {
        $application->load(['student', 'type', 'reviewer']);

        return view('leave::student-leave.show', compact('application'));
    }

    public function edit(StudentLeaveApplication $application)
    {
        if (! $application->isPending()) {
            return redirect()->route('leave.student.show', $application)->with('error', __('a2.leave_not_pending'));
        }

        return view('leave::student-leave.form', [
            'application' => $application->load('student'),
            'types' => LeaveType::forStudents()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request, StudentLeaveApplication $application, StudentLeaveService $studentLeave)
    {
        $data = $request->validate([
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $studentLeave->updateApplication($application, $data);

        return redirect()->route('leave.student.index')->with('status', __('a2.leave_updated'));
    }

    public function review(Request $request, StudentLeaveApplication $application, StudentLeaveService $studentLeave)
    {
        $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $studentLeave->review($application, $request->status, auth()->id(), $request->review_note);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('leave.student.index')
            ->with('status', __('a2.leave_'.$request->status));
    }

    public function destroy(StudentLeaveApplication $application)
    {
        $application->delete();

        return back()->with('status', __('kit.trashed', ['name' => $this->trashName($application)]));
    }
}
