<?php

namespace Modules\FrontOffice\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\FrontOffice\Models\PhoneCallLog;

class CallLogController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:front_office.view', only: ['index']),
            new Middleware('permission:front_office.create', only: ['create', 'store']),
            new Middleware('permission:front_office.edit', only: ['edit', 'update']),
            new Middleware('permission:front_office.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        $logs = PhoneCallLog::latest('call_date')->latest('id')->paginate(20);

        return view('frontoffice::call-logs.index', compact('logs'));
    }

    public function create()
    {
        return view('frontoffice::call-logs.form', ['log' => new PhoneCallLog]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        PhoneCallLog::create($data);

        return redirect()->route('frontoffice.callLogs.index')->with('status', 'Call log saved.');
    }

    public function edit(PhoneCallLog $callLog)
    {
        return view('frontoffice::call-logs.form', ['log' => $callLog]);
    }

    public function update(Request $request, PhoneCallLog $callLog)
    {
        $callLog->update($this->validated($request));

        return redirect()->route('frontoffice.callLogs.index')->with('status', 'Call log saved.');
    }

    public function destroy(PhoneCallLog $callLog)
    {
        $callLog->delete();

        return redirect()->route('frontoffice.callLogs.index')->with('status', 'Call log saved.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name'                => ['required', 'string', 'max:255'],
            'phone'               => ['required', 'string', 'max:40'],
            'call_type'           => ['required', 'in:incoming,outgoing'],
            // A record of something that already happened — a future date is a typo.
            'call_date'           => ['required', 'date', 'before_or_equal:today'],
            'call_duration'       => ['nullable', 'string', 'max:40'],
            'description'         => ['nullable', 'string'],
            'next_follow_up_date' => ['nullable', 'date'],
            'note'                => ['nullable', 'string', 'max:255'],
        ]);
    }
}
