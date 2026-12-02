<?php

namespace Modules\QuestionBank\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Modules\OnlineExam\Tests\Support\TrashLifecycle;
use Modules\QuestionBank\Models\QbPaper;
use Modules\QuestionBank\Tests\QuestionBankTestCase;

/** Question papers: the same trash contract. */
class QbPaperTrashTest extends QuestionBankTestCase
{
    use TrashLifecycle;

    protected function routeBase(): string
    {
        return 'qb.papers';
    }

    protected function viewVar(): string
    {
        return 'papers';
    }

    protected function model(): string
    {
        return QbPaper::class;
    }

    protected function make(string $name): Model
    {
        return QbPaper::create($this->paperPost(['name' => $name]) + ['exam_date' => null]);
    }
}
