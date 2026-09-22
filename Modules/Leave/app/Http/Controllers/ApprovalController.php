<?php

namespace Modules\Leave\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\HumanResource\Models\Staff;
use Modules\Leave\Models\LeaveApplication;
use Modules\Leave\Services\LeaveService;

class ApprovalController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:leave.approve', only: ['index', 'review']),
            new Middleware('permission:leave.view', only: ['balance']),
        ];
    }

    public function index()
    {
        $pending = LeaveApplication::status('pending')
            ->with(['staff', 'type'])
            ->latest('id')
            ->paginate(20);

        return view('leave::approvals.index', compact('pending'));
    }

    public function review(Request $request, LeaveApplication $application, LeaveService $leave)
    {
        $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $leave->review($application, $request->status, $request->review_note);
        } catch (\RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return redirect()->route('leave.approvals.index')
            ->with('status', 'Application '.$request->status.'.');
    }

    public function balance(Request $request, LeaveService $leave)
    {
        $staff = Staff::where('is_active', true)
            ->orderBy('full_name')
            ->get();

        $staffId = $request->integer('staff_id') ?: null;
        $sheet = $staffId ? $leave->balanceSheet($staffId) : null;

        return view('leave::balance', compact('staff', 'staffId', 'sheet'));
    }
}
