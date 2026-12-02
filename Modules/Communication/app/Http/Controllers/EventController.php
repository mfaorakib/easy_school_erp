<?php

namespace Modules\Communication\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Communication\Models\Event;

class EventController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        // One permission guards events; restore / force / bulk ride on it too.
        return [
            new Middleware('permission:communication.events'),
        ];
    }

    protected function trashModel(): string
    {
        return Event::class;
    }

    public function index(Request $request)
    {
        $events = $this->scopeTrash(Event::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'location', 'description']))
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('communication::events.index', compact('events'));
    }

    public function show(Event $event)
    {
        return view('communication::events.show', compact('event'));
    }

    public function create()
    {
        return view('communication::events.form', ['event' => new Event]);
    }

    public function store(Request $request)
    {
        Event::create($this->validated($request));

        return redirect()->route('communication.events.index')->with('status', __('a9.event_created'));
    }

    public function edit(Event $event)
    {
        return view('communication::events.form', compact('event'));
    }

    public function update(Request $request, Event $event)
    {
        $event->update($this->validated($request, $event));

        return redirect()->route('communication.events.index')->with('status', __('a9.event_updated'));
    }

    public function destroy(Event $event)
    {
        $event->delete();

        return redirect()->route('communication.events.index')->with('status', __('kit.trashed', ['name' => $event->title]));
    }

    private function validated(Request $request, ?Event $event = null): array
    {
        return $request->validate([
            // The same title on the same start date is a double entry (EV-1) -
            // it would list the event twice on the board and the calendar.
            'title' => [
                'required', 'string', 'max:200',
                Rule::unique('events', 'title')
                    ->where(fn ($q) => $q->where('start_date', $request->input('start_date')))
                    ->ignore($event?->id),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'start_date' => ['required', 'date', 'after:1999-12-31', 'before:2101-01-01'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date', 'before:2101-01-01'],
            'location' => ['nullable', 'string', 'max:150'],
        ], [
            'title.unique' => __('a9.event_duplicate'),
        ]);
    }
}
