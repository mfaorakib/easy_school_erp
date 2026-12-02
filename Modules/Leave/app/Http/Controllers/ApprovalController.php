<?php

namespace Modules\Leave\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\HumanResource\Models\Staff;
use Modules\Leave\Models\LeaveApplication;
use Modules\Leave\Services\LeaveService;

class ApprovalController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:leave.approve', only: ['index', 'show', 'review']),
            new Middleware('permission:leave.view', only: ['balance']),
        ];
    }

    public function index(Request $request)
    {
        $pending = LeaveApplication::status('pending')
            ->with(['staff', 'type'])
            ->tap(fn ($q) => TableQuery::search($q, $request, ['staff.full_name', 'type.name', 'reason']))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('leave::approvals.index', compact('pending'));
    }

    /** The application with its approve / reject panel. */
    public function show(LeaveApplication $application)
    {
        $application->load(['staff', 'type', 'reviewer']);

        return view('leave::applications.show', ['application' => $application, 'review' => true]);
    }

    public function review(Request $request, LeaveApplication $application, LeaveService $leave)
    {
        $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $leave->review($application, $request->status, $request->review_note);
        } catch (ValidationException $e) {
            // Shown as a toast on the page the reviewer is on (the list has no field to hang it on).
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('leave.approvals.index')
            ->with('status', __('a2.leave_'.$request->status));
    }

    public function balance(Request $request, LeaveService $leave)
    {
        $staff = Staff::where('is_active', true)
            ->orderBy('full_name')
            ->get()
            ->mapWithKeys(fn ($s) => [$s->id => $s->displayName()]);

        $staffId = $request->integer('staff_id') ?: null;
        $sheet = $staffId && $staff->has($staffId) ? $leave->balanceSheet($staffId) : null;

        return view('leave::balance', compact('staff', 'staffId', 'sheet'));
    }
}
