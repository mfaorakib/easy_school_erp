<?php

namespace Modules\AcademicCore\Http\Controllers\Care;

use Illuminate\Http\Request;
use Modules\AcademicCore\Models\Student;

/** After saving or cancelling, go back to the page the user came from (a ?return= path on this site), else to the student's care page. */
trait ReturnsToCaller
{
    protected function returnTo(Request $request, Student $student): string
    {
        $return = $request->input('return', $request->query('return'));

        // A path on this site only: no scheme or host, no "//" (protocol-relative), no backslash, no line breaks.
        if (is_string($return) && str_starts_with($return, '/') && ! str_starts_with($return, '//')
            && ! str_contains($return, '\\') && ! preg_match('/[\r\n]/', $return)) {
            return url($return);
        }

        return route('academic.students.care.index', $student);
    }
}
