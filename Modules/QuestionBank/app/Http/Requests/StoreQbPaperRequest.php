<?php

namespace Modules\QuestionBank\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\QuestionBank\Models\QbChapter;
use Modules\QuestionBank\Models\QbQuestion;

/**
 * Create a question paper, either from hand-picked questions or auto-generated.
 *
 * `instructions` is capped well under the TEXT column's 65,535 BYTES because a
 * Bangla letter is 3 bytes (emoji 4): 5,000 characters is at most 20,000 bytes.
 */
class StoreQbPaperRequest extends FormRequest
{
    public const MAX_INSTRUCTIONS = 5000;

    public const MAX_QUESTIONS = 1000; // total_marks tops out at 1000 and every question is worth at least 1

    public const MAX_CHAPTERS = 200;

    public function authorize(): bool
    {
        return true; // the routes' permission middleware decides who gets here
    }

    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:150'],
            // A plain <input type=date> only ever sends Y-m-d, and a strict
            // format stops "99999-01-01" (which `date` accepts) reaching the DATE column.
            'exam_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->whereNull('deleted_at')],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->whereNull('deleted_at')],
            'total_marks' => ['required', 'integer', 'min:1', 'max:1000'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'instructions' => ['nullable', 'string', 'max:'.self::MAX_INSTRUCTIONS],
            'mode' => ['required', 'in:manual,auto'],
        ];

        // Only the field set that belongs to the chosen mode is validated; the
        // other mode's inputs are ignored, so a stale hidden checkbox can't fail a save.
        return $rules + match ($this->mode()) {
            'manual' => [
                'question_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_QUESTIONS],
                'question_ids.*' => ['integer', 'min:1', 'distinct'],
            ],
            'auto' => [
                'chapter_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_CHAPTERS],
                'chapter_ids.*' => ['integer', 'min:1', 'distinct'],
                'auto_difficulty' => ['nullable', 'in:mixed,easy,medium,hard'],
            ],
            default => [],
        };
    }

    public function messages(): array
    {
        return [
            'question_ids.required' => 'Pick at least one question, or switch to auto-generation.',
            'question_ids.min' => 'Pick at least one question, or switch to auto-generation.',
            'question_ids.*.distinct' => 'The same question was selected twice.',
            'chapter_ids.required' => 'Pick at least one chapter for auto-generation.',
            'chapter_ids.min' => 'Pick at least one chapter for auto-generation.',
            'chapter_ids.*.distinct' => 'The same chapter was selected twice.',
            'exam_date.date_format' => 'The exam date must be a valid date (YYYY-MM-DD).',
            'exam_date.after_or_equal' => 'The exam date must be between 2000-01-01 and 2100-12-31.',
            'exam_date.before_or_equal' => 'The exam date must be between 2000-01-01 and 2100-12-31.',
            'instructions.max' => 'The instructions are too long (maximum '.self::MAX_INSTRUCTIONS.' characters).',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $errors = $validator->errors();
            if ($errors->hasAny(['class_id', 'subject_id', 'total_marks', 'mode'])) {
                return;
            }

            if ($this->mode() === 'manual' && ! $errors->hasAny(['question_ids', 'question_ids.*'])) {
                $this->checkQuestions($validator);
            }

            if ($this->mode() === 'auto' && ! $errors->hasAny(['chapter_ids', 'chapter_ids.*'])) {
                $this->checkChapters($validator);
            }
        });
    }

    /** @return list<int> */
    public function questionIds(): array
    {
        return array_values(array_unique(array_map('intval', (array) $this->input('question_ids', []))));
    }

    /** @return list<int> */
    public function chapterIds(): array
    {
        return array_values(array_unique(array_map('intval', (array) $this->input('chapter_ids', []))));
    }

    public function difficulty(): string
    {
        return $this->input('auto_difficulty') ?: 'mixed';
    }

    /** The columns of the paper itself - mode and its pickers are not paper columns. */
    public function paperAttributes(): array
    {
        return $this->safe()->only([
            'name', 'exam_date', 'class_id', 'subject_id', 'total_marks', 'duration_minutes', 'instructions',
        ]);
    }

    public function mode(): ?string
    {
        $mode = $this->input('mode');

        return is_string($mode) ? $mode : null;
    }

    private function checkQuestions(Validator $validator): void
    {
        $ids = $this->questionIds();

        // "1" and "01" are the same question; the paper/question pivot is
        // unique per pair, so a repeat would be a database error.
        if (count($ids) !== count((array) $this->input('question_ids', []))) {
            $validator->errors()->add('question_ids', 'The same question was selected twice.');

            return;
        }

        $questions = QbQuestion::whereIn('id', $ids)->get(['id', 'class_id', 'subject_id', 'marks', 'is_approved']);

        if ($questions->count() !== count($ids)) {
            $validator->errors()->add('question_ids', 'Some of the selected questions no longer exist - reload the page and pick again.');

            return;
        }

        $foreign = $questions->filter(fn ($q) => ! $q->is_approved
            || (int) $q->class_id !== $this->integer('class_id')
            || (int) $q->subject_id !== $this->integer('subject_id'));

        if ($foreign->isNotEmpty()) {
            $validator->errors()->add('question_ids', $foreign->count().' of the selected questions are not approved questions of this class and subject.');

            return;
        }

        $sum = (int) $questions->sum('marks');
        $total = $this->integer('total_marks');

        // Exactly equal, not "at most": the printed paper states the total in
        // its header, and a 47-mark paper headed "Total Marks: 50" is wrong
        // the moment it is handed to a class. Auto-generation holds the same line.
        if ($sum !== $total) {
            $gap = abs($total - $sum);
            $validator->errors()->add('question_ids', "The selected questions add up to {$sum} marks, but the paper's total is {$total} ("
                .($sum < $total ? "{$gap} short" : "{$gap} over").'). Select questions worth exactly '.$total.' marks, or change the total marks.');
        }
    }

    private function checkChapters(Validator $validator): void
    {
        $ids = $this->chapterIds();

        if (count($ids) !== count((array) $this->input('chapter_ids', []))) {
            $validator->errors()->add('chapter_ids', 'The same chapter was selected twice.');

            return;
        }

        $valid = QbChapter::whereIn('id', $ids)
            ->where('class_id', $this->integer('class_id'))
            ->where('subject_id', $this->integer('subject_id'))
            ->count();

        if ($valid !== count($ids)) {
            $validator->errors()->add('chapter_ids', 'Some of the selected chapters do not exist or belong to a different class/subject.');
        }
    }
}
