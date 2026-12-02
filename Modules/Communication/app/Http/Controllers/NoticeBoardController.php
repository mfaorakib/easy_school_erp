<?php

namespace Modules\Communication\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Communication\Models\Event;
use Modules\Communication\Models\Notice;

class NoticeBoardController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:communication.view'),
        ];
    }

    public function index()
    {
        $role = auth()->user()->getRoleNames()->first() ?? 'all';

        // The board shows recent notices only — published() has no date
        // bound, so without a limit this grows to every notice ever
        // published over the school's whole history.
        $notices = Notice::published()
            ->when($role !== 'super-admin', fn ($q) => $q->forRole($role))
            ->latest('notice_date')
            ->limit(30)
            ->get();

        // Paged, with its own page name so it never fights another list's ?page=.
        $events = Event::upcoming()->paginate(10, ['*'], 'events_page')->withQueryString();

        return view('communication::board.index', compact('notices', 'events', 'role'));
    }
}
