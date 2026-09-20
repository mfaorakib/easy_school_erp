<?php

namespace Modules\Printing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class PrintCenterController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:printing.use'),
        ];
    }

    public function index()
    {
        return view('printing::index');
    }
}
