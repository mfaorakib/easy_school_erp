<?php

namespace Tests\Feature;

use App\Support\SidebarNav;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * No two menu links may read the same in any language.
 *
 * "Exams" / "Results" used to appear under both Examination and Online Exam, "Settings" under both Question
 * Papers and Biometric, and the printable copies in Print Center repeated the names of the screens they print. In
 * a ~170-link menu (and in search results and the phone "More" page) a person cannot tell those apart. Some clashes
 * were only in a translation - Bengali had two "ফি আদায়", Arabic had three "الرسائل" - so every language is checked.
 */
class MenuLabelsTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, array<int, string>> normalised label => ["group/slug", ...] for links sharing it */
    private function duplicates(string $locale): array
    {
        app()->setLocale($locale);

        $byLabel = [];
        foreach (app(SidebarNav::class)->groups() as $groupKey => $group) {
            foreach ($group['links'] as $link) {
                $byLabel[mb_strtolower(trim((string) $link[1]))][] = $groupKey.'/'.$link[0];
            }
        }

        return array_filter($byLabel, fn ($where) => count($where) > 1);
    }

    public function test_no_two_menu_links_share_a_label_in_any_language(): void
    {
        foreach (['en', 'bn', 'ar'] as $locale) {
            $this->assertSame([], $this->duplicates($locale), "two menu links read the same in [$locale]");
        }
    }

    public function test_the_print_center_copies_say_they_are_prints(): void
    {
        app()->setLocale('en');
        $links = collect(app(SidebarNav::class)->groups()['print_center']['links'])->keyBy(0);

        foreach (['tabulation' => 'Tabulation Sheet (Print)', 'seat_plan' => 'Seat Plan (Print)', 'student_list' => 'Student List (Print)', 'class_routine_print' => 'Class Routine (Print)', 'teacher_routine_print' => 'Teacher Routine (Print)'] as $slug => $label) {
            $this->assertSame($label, $links[$slug][1]);
        }
    }

    public function test_the_online_exam_pages_are_named_as_such(): void
    {
        app()->setLocale('en');
        $groups = app(SidebarNav::class)->groups();

        $this->assertSame(['Online Exams', 'Online Results'], [
            collect($groups['online_exam']['links'])->firstWhere(0, 'exams')[1],
            collect($groups['online_exam']['links'])->firstWhere(0, 'results')[1],
        ]);
        $this->assertSame('Exams', collect($groups['examination']['links'])->firstWhere(0, 'exams')[1], 'the main Examination screens keep their plain names');
    }

    public function test_a_renamed_page_is_still_found_by_its_old_name_in_every_language(): void
    {
        app()->setLocale('en');
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $pages = collect($this->getJson(route('search.pages'))->json());

        // "Results" on the Online Exam screens is now "Online Results" - but a clerk who types the old word still finds it.
        $online = $pages->firstWhere('url', route('onlineexam.results.index'));
        $this->assertSame('Online Results', $online['label']);
        foreach (['results', 'ফলাফল', 'النتائج'] as $oldWord) {
            $this->assertStringContainsString($oldWord, $online['keywords'], "'$oldWord' still finds Online Results");
        }

        // The print copy still answers to the screen's name.
        $print = $pages->firstWhere('url', route('printing.seat_plan'));
        $this->assertSame('Seat Plan (Print)', $print['label']);
        $this->assertStringContainsString('seat plan', $print['keywords']);
    }

    public function test_the_three_languages_have_the_same_menu_label_keys_and_real_translations(): void
    {
        $en = trans('nl', [], 'en');
        $this->assertSame(array_keys($en), array_keys(trans('nl', [], 'bn')));
        $this->assertSame(array_keys($en), array_keys(trans('nl', [], 'ar')));

        foreach ($en as $key => $english) {
            $this->assertNotSame($english, trans('nl.'.$key, [], 'bn'), "bn $key is a real translation");
            $this->assertNotSame($english, trans('nl.'.$key, [], 'ar'), "ar $key is a real translation");
        }
    }
}
