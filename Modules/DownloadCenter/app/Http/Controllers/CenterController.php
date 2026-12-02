<?php

namespace Modules\DownloadCenter\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\DownloadCenter\Models\ContentType;
use Modules\DownloadCenter\Models\DownloadContent;

/**
 * The reader's view of the Download Center: what the signed-in person may open.
 * Staff come in through the `download_center.view` permission; students and
 * parents (D-2) through their role, so it works on a database whose role
 * defaults were seeded before this screen existed.
 */
class CenterController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware(function ($request, $next) {
                $user = $request->user();

                abort_unless(
                    $user && ($user->can('download_center.view') || $user->hasAnyRole(['student', 'parent'])),
                    403
                );

                return $next($request);
            }),
        ];
    }

    public function index(Request $request)
    {
        $contents = DownloadContent::visibleTo($request->user())
            ->with(['type', 'schoolClass', 'section'])
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'description', 'type.name']))
            ->when($request->integer('content_type_id'), fn ($q, $id) => $q->where('content_type_id', $id))
            ->latest('publish_date')
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('downloadcenter::center.index', [
            'contents' => $contents,
            'types' => ContentType::active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }
}
