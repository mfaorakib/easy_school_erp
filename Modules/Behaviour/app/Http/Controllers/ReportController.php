<?php

namespace Modules\Behaviour\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Behaviour\Services\BehaviourService;

class ReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:behaviour.view', only: ['index']),
        ];
    }

    /**
     * Show per-student behaviour point totals (route: behaviour.report.index).
     */
    public function index()
    {
        $totals = app(BehaviourService::class)->studentTotals();

        return view('behaviour::report.index', compact('totals'));
    }
}
