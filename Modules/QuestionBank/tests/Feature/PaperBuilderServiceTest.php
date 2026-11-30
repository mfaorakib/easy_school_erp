<?php

namespace Modules\QuestionBank\Tests\Feature;

use Illuminate\Validation\ValidationException;
use Modules\QuestionBank\Models\QbPaper;
use Modules\QuestionBank\Services\PaperBuilderService;
use Modules\QuestionBank\Tests\QuestionBankTestCase;
use ReflectionMethod;

class PaperBuilderServiceTest extends QuestionBankTestCase
{
    /** The qb_papers columns of a valid paper (a form post minus its `mode`). */
    private function paperAttributes(array $overrides = []): array
    {
        return array_diff_key($this->paperPost($overrides), ['mode' => true]);
    }

    /** The exact subset-sum search that backs up the random fill. */
    private function exactCounts(array $available, int $target): ?array
    {
        $method = new ReflectionMethod(PaperBuilderService::class, 'exactCounts');

        return $method->invoke(new PaperBuilderService, $available, $target);
    }

    public function test_the_exact_search_finds_a_combination_a_greedy_fill_can_miss(): void
    {
        // 7 from 3s and 2s: picking 3+3 strands the last mark, 3+2+2 works.
        $counts = $this->exactCounts([3 => 2, 2 => 3], 7);

        $this->assertNotNull($counts);
        $this->assertSame(7, array_sum(array_map(fn ($marks, $copies) => $marks * $copies, array_keys($counts), $counts)));
    }

    public function test_the_exact_search_never_uses_more_questions_than_exist(): void
    {
        $counts = $this->exactCounts([5 => 1, 3 => 1, 1 => 1], 9);
        ksort($counts); // the search visits the values in random order

        $this->assertSame([1 => 1, 3 => 1, 5 => 1], $counts);
        $this->assertNull($this->exactCounts([5 => 1, 3 => 1, 1 => 1], 10));
    }

    public function test_the_exact_search_reports_an_unreachable_total(): void
    {
        $this->assertNull($this->exactCounts([4 => 5], 6));
        $this->assertNull($this->exactCounts([10 => 1], 1000));
    }

    public function test_it_copes_with_a_large_pool_and_the_biggest_total(): void
    {
        $available = [];
        foreach (range(1, 100) as $marks) {
            $available[$marks] = 12;
        }

        $counts = $this->exactCounts($available, 1000);

        $this->assertNotNull($counts);
        $this->assertSame(1000, array_sum(array_map(fn ($marks, $copies) => $marks * $copies, array_keys($counts), $counts)));
    }

    public function test_a_failed_auto_build_rolls_the_paper_row_back(): void
    {
        $chapter = $this->chapter();
        $this->question($chapter, 4);

        try {
            app(PaperBuilderService::class)->create(
                $this->paperAttributes(['total_marks' => 50, 'created_by' => auth()->id()]),
                'auto',
                [],
                [$chapter->id],
                'mixed',
            );
            $this->fail('A build that cannot reach 50 marks must throw.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('chapter_ids', $e->errors());
        }

        $this->assertSame(0, QbPaper::count());
    }

    public function test_a_paper_is_built_from_the_papers_own_class_and_subject_only(): void
    {
        $mine = $this->chapter();
        $this->question($mine, 5);
        // A question whose chapter is in this class/subject but which was filed under another class by mistake.
        $this->question($mine, 5, ['class_id' => $this->otherClass()->id]);

        $paper = app(PaperBuilderService::class)->create(
            $this->paperAttributes(['total_marks' => 5]),
            'auto',
            [],
            [$mine->id],
            'mixed',
        );

        $this->assertSame(1, $paper->questions()->count());
    }
}
