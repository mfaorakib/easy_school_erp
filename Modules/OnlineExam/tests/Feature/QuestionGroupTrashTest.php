<?php

namespace Modules\OnlineExam\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Modules\OnlineExam\Models\QuestionGroup;
use Modules\OnlineExam\Tests\OnlineExamTestCase;
use Modules\OnlineExam\Tests\Support\TrashLifecycle;

/** MCQ groups: soft delete -> Trash -> restore -> force, bulk, pagination, permissions. */
class QuestionGroupTrashTest extends OnlineExamTestCase
{
    use TrashLifecycle;

    protected function routeBase(): string
    {
        return 'onlineexam.groups';
    }

    protected function viewVar(): string
    {
        return 'groups';
    }

    protected function model(): string
    {
        return QuestionGroup::class;
    }

    protected function make(string $name): Model
    {
        return $this->group($name);
    }
}
