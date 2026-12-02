<?php

namespace Modules\Printing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Foundation\Models\Department;
use Modules\Foundation\Models\Designation;
use Modules\Printing\Http\Controllers\Concerns\RendersSheet;
use Modules\Printing\Services\SheetService;

/** The staff list, optionally for one department and/or designation. */
class StaffDirectoryController extends Controller implements HasMiddleware
{
    use RendersSheet;

    public static function middleware(): array
    {
        return [new Middleware('permission:printing.use')];
    }

    public function index()
    {
        return view('printing::forms.staff_directory', [
            'departments' => Department::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'designations' => Designation::where('is_active', true)->orderBy('title')->pluck('title', 'id'),
        ]);
    }

    public function generate(Request $request, SheetService $sheets)
    {
        $request->validate([
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'designation_id' => ['nullable', 'integer', 'exists:designations,id'],
        ]);

        $data = $sheets->staffDirectory($request->integer('department_id') ?: null, $request->integer('designation_id') ?: null);

        return $this->renderSheet($request, 'printing::sheets.staff_directory', $data, __('p2.staff_directory_title'), 'staff-directory.pdf', 'P', 'printing.staff_directory');
    }
}
