<?php

namespace Modules\QuestionBank\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\QuestionBank\Models\QbPaper;
use Modules\QuestionBank\Models\QbQuestion;

class PaperBuilderService
{
    /** How many random fills to try before falling back to an exact search. */
    private const RANDOM_ATTEMPTS = 25;

    /**
     * Creates the paper AND its questions in one transaction, so a build that
     * cannot be completed leaves nothing behind (no empty or short paper in the
     * list).
     *
     * @param  array<string, mixed>  $paper  qb_papers columns (name, class_id, total_marks, ...)
     * @param  list<int>  $questionIds  manual mode: the hand-picked questions, in order
     * @param  list<int>  $chapterIds  auto mode: the chapters to draw from
     *
     * @throws ValidationException when an auto build cannot reach the paper's total
     */
    public function create(array $paper, string $mode, array $questionIds = [], array $chapterIds = [], ?string $difficulty = null): QbPaper
    {
        return DB::transaction(function () use ($paper, $mode, $questionIds, $chapterIds, $difficulty) {
            $model = QbPaper::create($paper);

            if ($mode === 'manual') {
                foreach (array_values($questionIds) as $position => $questionId) {
                    $model->questions()->attach($questionId, ['position' => $position]);
                }
            } else {
                $this->autoGenerate($model, $chapterIds, $difficulty);
            }

            return $model;
        });
    }

    /**
     * Fills a paper with random approved questions from the given chapters so
     * that their marks add up to EXACTLY the paper's total.
     *
     * A random greedy fill is tried first (it gives a different paper every
     * time); when it paints itself into a corner - e.g. 7 marks from a pool of
     * 2s and 3s: picking 3+3 strands the last mark - an exact subset-sum search
     * finds a combination if one exists. If none does, nothing is attached and
     * a validation error says why.
     *
     * @throws ValidationException
     */
    public function autoGenerate(QbPaper $paper, array $chapterIds, ?string $difficulty = null): int
    {
        $difficulty = $difficulty ?: 'mixed';
        $target = (int) $paper->total_marks;

        $pool = QbQuestion::where('is_approved', true)
            ->where('class_id', $paper->class_id)
            ->where('subject_id', $paper->subject_id)
            ->whereIn('qb_chapter_id', $chapterIds)
            ->when($difficulty !== 'mixed', fn ($q) => $q->where('difficulty', $difficulty))
            ->get(['id', 'marks']);

        $qualifier = $difficulty === 'mixed' ? '' : " of {$difficulty} difficulty";

        if ($pool->isEmpty()) {
            throw ValidationException::withMessages([
                'chapter_ids' => "The selected chapters have no approved questions{$qualifier}, so a paper cannot be generated. Approve or add questions, or pick other chapters.",
            ]);
        }

        $picked = $this->pickExactly($pool, $target);

        if ($picked === null) {
            $available = (int) $pool->sum('marks');
            $reason = $available < $target
                ? "they only add up to {$available} marks in total"
                : "no combination of them adds up to exactly {$target} marks";

            throw ValidationException::withMessages([
                'chapter_ids' => "The {$pool->count()} approved question(s){$qualifier} in the selected chapters cannot make a {$target}-mark paper: {$reason}. "
                    .'Add more questions, pick more chapters, or change the total marks.',
            ]);
        }

        foreach ($picked->values() as $position => $question) {
            $paper->questions()->attach($question->id, ['position' => $position]);
        }

        return $picked->count();
    }

    /**
     * A random set of questions worth exactly $target marks, or null when no
     * such set exists.
     *
     * @param  Collection<int, QbQuestion>  $pool
     * @return Collection<int, QbQuestion>|null
     */
    private function pickExactly(Collection $pool, int $target): ?Collection
    {
        for ($attempt = 0; $attempt < self::RANDOM_ATTEMPTS; $attempt++) {
            $remaining = $target;
            $picked = collect();

            foreach ($pool->shuffle() as $question) {
                if ($remaining === 0) {
                    break;
                }
                if ($question->marks > $remaining) {
                    continue; // too big for what's left - try a smaller one instead
                }
                $picked->push($question);
                $remaining -= $question->marks;
            }

            if ($remaining === 0) {
                return $picked;
            }
        }

        // Questions are worth 1..100 marks, so at most 100 distinct values: search
        // over "how many questions of each value" rather than over every question.
        $byMarks = $pool->shuffle()->groupBy(fn ($q) => (int) $q->marks);
        $counts = $this->exactCounts($byMarks->map->count()->all(), $target);

        if ($counts === null) {
            return null;
        }

        return collect($counts)
            ->flatMap(fn (int $take, int $marks) => $byMarks[$marks]->take($take))
            ->shuffle()
            ->values();
    }

    /**
     * Bounded subset-sum: which copies-per-value reach $target exactly?
     *
     * @param  array<int,int>  $available  marks value => how many questions have it
     * @return array<int,int>|null marks value => how many to take, or null if $target is unreachable
     */
    private function exactCounts(array $available, int $target): ?array
    {
        $values = array_keys($available);
        shuffle($values);

        $reach = array_fill(0, $target + 1, false);
        $reach[0] = true;
        $used = []; // $used[$i][$sum] = copies of $values[$i] taken the first time $sum became reachable

        foreach ($values as $i => $marks) {
            $next = $reach;
            $used[$i] = array_fill(0, $target + 1, 0);

            for ($sum = 0; $sum <= $target; $sum++) {
                if (! $reach[$sum]) {
                    continue;
                }
                for ($copies = 1; $copies <= $available[$marks]; $copies++) {
                    $to = $sum + $copies * $marks;
                    if ($to > $target) {
                        break;
                    }
                    if (! $next[$to]) {
                        $next[$to] = true;
                        $used[$i][$to] = $copies;
                    }
                }
            }

            $reach = $next;
        }

        if (! $reach[$target]) {
            return null;
        }

        $counts = [];
        $sum = $target;
        for ($i = count($values) - 1; $i >= 0; $i--) {
            $copies = $used[$i][$sum];
            if ($copies > 0) {
                $counts[$values[$i]] = $copies;
                $sum -= $copies * $values[$i];
            }
        }

        return $counts;
    }
}
