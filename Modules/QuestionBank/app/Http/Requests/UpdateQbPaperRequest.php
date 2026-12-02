<?php

namespace Modules\QuestionBank\Http\Requests;

use Modules\QuestionBank\Models\QbPaper;

/**
 * Edit a saved paper: its name / date / duration / instructions, its total marks and
 * which questions it holds.
 *
 * The class and subject are not editable (the questions belong to them), and an edit
 * always lists the questions by hand - so the same rules as a manual create apply:
 * approved questions of this class and subject whose marks add up to exactly the total.
 */
class UpdateQbPaperRequest extends StoreQbPaperRequest
{
    protected function prepareForValidation(): void
    {
        /** @var QbPaper $paper */
        $paper = $this->route('paper');

        $this->merge([
            'class_id' => $paper->class_id,
            'subject_id' => $paper->subject_id,
            'mode' => 'manual',
        ]);
    }
}
