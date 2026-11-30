<?php

namespace Modules\QuestionBank\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\QuestionBank\Models\QbQuestion;

/**
 * Add / edit a written question.
 *
 * The limits on the free-text fields are in CHARACTERS and deliberately well
 * under the TEXT column's 65,535 BYTES: a Bangla letter is 3 bytes in utf8mb4
 * (an emoji 4), so a "65,000 character" cap would still overflow the column
 * and surface as a 500. 10,000 x 4 bytes = 40,000, which always fits.
 */
class QbQuestionRequest extends FormRequest
{
    public const MAX_TEXT = 10000;

    public const MAX_OPTION = 255; // qb_question_options.option_text is a VARCHAR(255)

    public const MAX_OPTIONS = 10; // qb_question_options.position is a tinyint; a paper never needs more than a handful

    public function authorize(): bool
    {
        return true; // the routes' permission middleware decides who gets here
    }

    public function rules(): array
    {
        $rules = [
            'qb_chapter_id' => ['required', 'integer', Rule::exists('qb_chapters', 'id')->whereNull('deleted_at')],
            'type' => ['required', 'in:mcq,true_false,theory'],
            'question_text' => ['required', 'string', 'max:'.self::MAX_TEXT],
            'marks' => ['required', 'integer', 'min:1', 'max:100'],
            'difficulty' => ['required', 'in:easy,medium,hard'],
        ];

        // The answer is always mandatory, but WHERE it comes from depends on
        // the type - an MCQ's answer is "whichever option is marked correct",
        // not a separately-typed field.
        return $rules + match ($this->questionType()) {
            QbQuestion::TYPE_MCQ => [
                'options' => ['required', 'array', 'min:2', 'max:'.self::MAX_OPTIONS],
                // Blank slots are allowed (the form always shows four inputs);
                // withValidator() then requires at least two real ones.
                'options.*' => ['nullable', 'string', 'max:'.self::MAX_OPTION],
                'correct_option_index' => ['required', 'integer', 'min:0'],
            ],
            QbQuestion::TYPE_TRUE_FALSE => [
                'answer_text' => ['required', 'in:true,false'],
            ],
            QbQuestion::TYPE_THEORY => [
                'answer_text' => ['required', 'string', 'max:'.self::MAX_TEXT],
            ],
            default => [],
        };
    }

    public function messages(): array
    {
        return [
            'question_text.max' => 'The question is too long (maximum '.self::MAX_TEXT.' characters).',
            'answer_text.max' => 'The answer is too long (maximum '.self::MAX_TEXT.' characters).',
            'options.*.max' => 'An option may not be longer than '.self::MAX_OPTION.' characters.',
            'options.max' => 'An MCQ may have at most '.self::MAX_OPTIONS.' options.',
            'correct_option_index.required' => 'Mark which option is the correct one.',
            'qb_chapter_id.exists' => 'The selected chapter no longer exists.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->questionType() !== QbQuestion::TYPE_MCQ
                || $validator->errors()->hasAny(['options', 'options.*', 'correct_option_index'])) {
                return;
            }

            $choices = $this->mcqChoices();

            if (count($choices['options']) < 2) {
                $validator->errors()->add('options', 'Fill in at least two options.');

                return;
            }

            $seen = [];
            foreach ($choices['options'] as $text) {
                $key = mb_strtolower(trim($text));
                if (isset($seen[$key])) {
                    $validator->errors()->add('options', 'Two of the options are identical ("'.$text.'") - every option must be different.');

                    return;
                }
                $seen[$key] = true;
            }

            if ($choices['correct'] === null) {
                $validator->errors()->add('correct_option_index', 'The option marked as correct is blank or does not exist - pick one of the filled-in options.');
            }
        });
    }

    /**
     * The submitted options, minus blank slots, plus where the "correct" radio
     * landed once those blanks are gone.
     *
     * The radio's value is the POSITION OF THE INPUT ON THE FORM (0-3), blanks
     * included - so slot 2 can be the right answer while only slots 0 and 2
     * are filled in. Stored positions are compacted (0..n-1 over the real
     * options) so the edit form, which lists stored options in order, shows
     * the same radio ticked that the teacher ticked.
     *
     * @return array{options: list<string>, correct: int|null} `correct` is an
     *                                                         index into `options`, or null when the radio points at a blank or missing slot
     */
    public function mcqChoices(): array
    {
        $submitted = $this->input('options', []);
        $submitted = is_array($submitted) ? array_values($submitted) : [];
        $slot = $this->input('correct_option_index');
        $slot = is_scalar($slot) && filter_var($slot, FILTER_VALIDATE_INT) !== false ? (int) $slot : null;

        $options = [];
        $correct = null;
        foreach ($submitted as $i => $text) {
            if (! is_string($text) || trim($text) === '') {
                continue;
            }
            if ($i === $slot) {
                $correct = count($options);
            }
            $options[] = $text;
        }

        return ['options' => $options, 'correct' => $correct];
    }

    /** The text that is stored as the question's answer. */
    public function answerText(): string
    {
        if ($this->questionType() === QbQuestion::TYPE_MCQ) {
            $choices = $this->mcqChoices();

            return (string) ($choices['options'][$choices['correct']] ?? '');
        }

        return (string) $this->input('answer_text');
    }

    private function questionType(): ?string
    {
        $type = $this->input('type');

        return is_string($type) ? $type : null;
    }
}
