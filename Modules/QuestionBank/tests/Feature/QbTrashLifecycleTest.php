<?php

namespace Modules\QuestionBank\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Modules\OnlineExam\Tests\Support\TrashLifecycle;
use Modules\QuestionBank\Models\QbChapter;
use Modules\QuestionBank\Tests\QuestionBankTestCase;

/** Chapters: soft delete -> Trash -> restore -> force, bulk, pagination, permissions. */
class QbTrashLifecycleTest extends QuestionBankTestCase
{
    use TrashLifecycle;

    protected function routeBase(): string
    {
        return 'qb.chapters';
    }

    protected function viewVar(): string
    {
        return 'chapters';
    }

    protected function model(): string
    {
        return QbChapter::class;
    }

    protected function make(string $name): Model
    {
        return $this->chapter($name);
    }
}
