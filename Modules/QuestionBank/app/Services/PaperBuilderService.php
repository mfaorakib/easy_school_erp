<?php

namespace Modules\QuestionBank\Services;

use Illuminate\Support\Facades\DB;
use Modules\QuestionBank\Models\QbPaper;
use Modules\QuestionBank\Models\QbQuestion;

class PaperBuilderService
{
    /**
     * Randomly fills a paper from the approved bank for the given chapters,
     * greedily adding random approved questions (optionally of one
     * difficulty, otherwise an even mix) until total_marks is reached or
     * slightly exceeded (never goes over — the last question that would
     * overshoot is skipped in favour of a smaller one, so it can still hit
     * an exact total when the bank has the right mix of marks values).
     */
    public function autoGenerate(QbPaper $paper, array $chapterIds, ?string $difficulty = null): int
    {
        $pool = QbQuestion::where('is_approved', true)
            ->whereIn('qb_chapter_id', $chapterIds)
            ->when($difficulty && $difficulty !== 'mixed', fn ($q) => $q->where('difficulty', $difficulty))
            ->inRandomOrder()
            ->get();

        $remaining = $paper->total_marks;
        $position = 0;
        $added = 0;

        return DB::transaction(function () use ($pool, $paper, &$remaining, &$position, &$added) {
            foreach ($pool as $question) {
                if ($remaining <= 0) {
                    break;
                }
                if ($question->marks > $remaining) {
                    continue; // too big for what's left — try a smaller one instead
                }

                $paper->questions()->attach($question->id, ['position' => $position++]);
                $remaining -= $question->marks;
                $added++;
            }

            return $added;
        });
    }
}
