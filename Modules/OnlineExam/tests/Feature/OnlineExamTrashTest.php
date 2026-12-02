<?php

namespace Modules\OnlineExam\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Modules\OnlineExam\Models\OnlineExam;
use Modules\OnlineExam\Tests\OnlineExamTestCase;
use Modules\OnlineExam\Tests\Support\TrashLifecycle;

/** Online exams: the same trash contract. */
class OnlineExamTrashTest extends OnlineExamTestCase
{
    use TrashLifecycle;

    protected function routeBase(): string
    {
        return 'onlineexam.exams';
    }

    protected function viewVar(): string
    {
        return 'exams';
    }

    protected function model(): string
    {
        return OnlineExam::class;
    }

    protected function make(string $name): Model
    {
        return $this->exam($name);
    }
}
