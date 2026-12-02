<?php

namespace Modules\QuestionBank\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Modules\OnlineExam\Tests\Support\TrashLifecycle;
use Modules\QuestionBank\Models\QbQuestion;
use Modules\QuestionBank\Tests\QuestionBankTestCase;

/** Written questions: the same trash contract. */
class QbQuestionTrashTest extends QuestionBankTestCase
{
    use TrashLifecycle;

    protected function routeBase(): string
    {
        return 'qb.questions';
    }

    protected function viewVar(): string
    {
        return 'questions';
    }

    protected function model(): string
    {
        return QbQuestion::class;
    }

    protected function make(string $name): Model
    {
        return $this->question($this->defaultChapter(), 1, ['question_text' => $name]);
    }
}
