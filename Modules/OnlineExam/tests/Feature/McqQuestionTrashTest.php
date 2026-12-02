<?php

namespace Modules\OnlineExam\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Modules\OnlineExam\Models\QuestionBank;
use Modules\OnlineExam\Tests\OnlineExamTestCase;
use Modules\OnlineExam\Tests\Support\TrashLifecycle;

/** The MCQ / true-false question bank: the same trash contract. */
class McqQuestionTrashTest extends OnlineExamTestCase
{
    use TrashLifecycle;

    protected function routeBase(): string
    {
        return 'onlineexam.questions';
    }

    protected function viewVar(): string
    {
        return 'questions';
    }

    protected function model(): string
    {
        return QuestionBank::class;
    }

    protected function make(string $name): Model
    {
        return $this->question($name);
    }
}
