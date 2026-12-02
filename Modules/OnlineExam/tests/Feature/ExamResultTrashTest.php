<?php

namespace Modules\OnlineExam\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\OnlineExam\Models\OnlineExam;
use Modules\OnlineExam\Models\OnlineExamAttempt;
use Modules\OnlineExam\Tests\OnlineExamTestCase;
use Modules\OnlineExam\Tests\Support\TrashLifecycle;

/** Student attempts (the Results list): the same trash contract. */
class ExamResultTrashTest extends OnlineExamTestCase
{
    use TrashLifecycle;

    private ?OnlineExam $theExam = null;

    protected function routeBase(): string
    {
        return 'onlineexam.results';
    }

    protected function viewVar(): string
    {
        return 'attempts';
    }

    protected function model(): string
    {
        return OnlineExamAttempt::class;
    }

    protected function make(string $name): Model
    {
        $this->theExam ??= $this->liveExam();
        $student = app(StudentAdmissionService::class)->admit(['first_name' => $name] + $this->cs);

        return OnlineExamAttempt::create([
            'online_exam_id' => $this->theExam->id, 'student_id' => $student->id,
            'status' => OnlineExamAttempt::STATUS_SUBMITTED, 'submitted_at' => now(), 'total_marks' => 0,
        ]);
    }
}
