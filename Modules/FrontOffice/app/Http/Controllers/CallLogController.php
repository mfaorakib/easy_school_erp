<?php

namespace Modules\FrontOffice\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Rules\PhoneNumber;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\FrontOffice\Models\PhoneCallLog;

class CallLogController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:front_office.view', only: ['index', 'show']),
            new Middleware('permission:front_office.create', only: ['create', 'store']),
            new Middleware('permission:front_office.edit', only: ['edit', 'update']),
            new Middleware('permission:front_office.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return PhoneCallLog::class;
    }

    public function index(Request $request)
    {
        $logs = $this->scopeTrash(PhoneCallLog::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'phone', 'description', 'note']))
            ->when(in_array($request->query('call_type'), ['incoming', 'outgoing'], true), fn ($q) => $q->where('call_type', $request->query('call_type')))
            ->when($this->date($request, 'from'), fn ($q, $d) => $q->whereDate('call_date', '>=', $d))
            ->when($this->date($request, 'to'), fn ($q, $d) => $q->whereDate('call_date', '<=', $d))
            ->latest('call_date')->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('frontoffice::call-logs.index', compact('logs'));
    }

    public function show(PhoneCallLog $callLog)
    {
        return view('frontoffice::call-logs.show', ['log' => $callLog]);
    }

    public function create()
    {
        return view('frontoffice::call-logs.form', ['log' => new PhoneCallLog(['call_type' => 'incoming', 'call_date' => now()])]);
    }

    public function store(Request $request)
    {
        PhoneCallLog::create($this->validated($request));

        return redirect()->route('frontoffice.callLogs.index')->with('status', __('a8.call_saved'));
    }

    public function edit(PhoneCallLog $callLog)
    {
        return view('frontoffice::call-logs.form', ['log' => $callLog]);
    }

    public function update(Request $request, PhoneCallLog $callLog)
    {
        $callLog->update($this->validated($request));

        return redirect()->route('frontoffice.callLogs.index')->with('status', __('a8.call_saved'));
    }

    public function destroy(PhoneCallLog $callLog)
    {
        $callLog->delete();

        return redirect()->route('frontoffice.callLogs.index')->with('status', __('kit.trashed', ['name' => $callLog->name]));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:40', new PhoneNumber],
            'call_type' => ['required', 'in:incoming,outgoing'],
            // A record of something that already happened — a future date is a typo.
            'call_date' => ['required', 'date', 'after:1990-01-01', 'before_or_equal:today'],
            // Minutes, 0 to a full day. It used to be free text ("abc" was accepted - QA FO-1).
            'call_duration' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'description' => ['nullable', 'string', 'max:5000'],
            'next_follow_up_date' => ['nullable', 'date', 'after_or_equal:call_date', 'before:2100-01-01'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function date(Request $request, string $key): ?string
    {
        $v = $request->query($key);
        $d = is_string($v) ? \DateTime::createFromFormat('!Y-m-d', $v) : false;

        return $d && $d->format('Y-m-d') === $v ? $v : null;
    }
}
