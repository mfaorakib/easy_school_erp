<?php

namespace Modules\Homework\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Homework\Models\Homework;

class OverviewController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:homework.view'),
        ];
    }

    public function index(Request $request)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        $homeworks = Homework::with(['schoolClass', 'section', 'subject', 'teacher'])
            ->withCount('students')
            ->withCount(['students as completed_count' => fn ($q) => $q->where('is_complete', true)])
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'subject.name']))
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->latest('homework_date')->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('homework::overview.index', [
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'classId' => $classId,
            'sectionId' => $sectionId,
            'homeworks' => $homeworks,
        ]);
    }
}
