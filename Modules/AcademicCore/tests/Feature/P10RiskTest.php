<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentRiskService;
use Modules\AcademicCore\Support\RiskSettings;
use Modules\AcademicCore\Tests\Support\P10Fixtures;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Behaviour\Models\BehaviourType;
use Tests\TestCase;

/** Every early-warning flag: it fires, and it does not fire one step short of its threshold. */
class P10RiskTest extends TestCase
{
    use P10Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->shareErrors();
        $this->actingAsRole('super-admin');
    }

    public function test_low_attendance_fires_below_the_limit_and_not_at_it(): void
    {
        // 20 marked days, an absence every fourth day and none at the end (so no streak).
        $exactly75 = $this->child('Exactly75', '0171000001');
        $this->attend($exactly75, 'PPPAPPPAPPPAPPPAPPPA');          // 15/20 = 75.0 %
        $below = $this->child('Below75', '0171000002');
        $this->attend($below, 'PPAPPAPPAPPAPPAPPAPA');              // 13/20 = 65 % (still no streak)
        $critical = $this->child('Critical', '0171000003');
        $this->attend($critical, 'PAPAPAPAPAPAPAPAPAPA');           // 50 %... critical is BELOW 50 so use one more absence
        $reallyBad = $this->child('ReallyBad', '0171000004');
        $this->attend($reallyBad, 'PAAPAAPAAPAAPAAPAAPA');          // 7/20 = 35 %

        $this->assertArrayNotHasKey('low_attendance', $this->flagsByCode($exactly75), 'exactly the limit is fine');
        $this->assertSame('warning', $this->flagsByCode($below)['low_attendance']['severity']);
        $this->assertSame('warning', $this->flagsByCode($critical)['low_attendance']['severity'], 'exactly 50 % is not below the critical limit');
        $this->assertSame('critical', $this->flagsByCode($reallyBad)['low_attendance']['severity']);
    }

    public function test_attendance_is_not_judged_on_too_few_marked_days(): void
    {
        $new = $this->child('JustJoined');
        $this->attend($new, 'AAAP');                                  // 25 % but only 4 marked days (minimum is 5)

        $this->assertArrayNotHasKey('low_attendance', $this->flagsByCode($new));
    }

    public function test_the_absent_streak_fires_at_the_limit_and_escalates_at_the_critical_limit(): void
    {
        $two = $this->child('TwoInARow', '0171000011');
        $this->attend($two, str_repeat('P', 18).'AA');
        $three = $this->child('ThreeInARow', '0171000012');
        $this->attend($three, str_repeat('P', 17).'AAA');
        $seven = $this->child('SevenInARow', '0171000013');
        $this->attend($seven, str_repeat('P', 13).str_repeat('A', 7));
        $broken = $this->child('BrokenStreak', '0171000014');
        $this->attend($broken, str_repeat('P', 15).'AAAPA');          // the streak is broken by a present day at the end

        $this->assertArrayNotHasKey('absent_streak', $this->flagsByCode($two));
        $this->assertSame('warning', $this->flagsByCode($three)['absent_streak']['severity']);
        $this->assertSame('critical', $this->flagsByCode($seven)['absent_streak']['severity']);
        $this->assertArrayNotHasKey('absent_streak', $this->flagsByCode($broken));
        $this->assertSame(today()->subDays(3)->toDateString(), $this->flagsByCode($three)['absent_streak']['since']->toDateString());
    }

    public function test_repeated_late_arrivals_fire_at_the_limit(): void
    {
        $four = $this->child('FourLate', '0171000021');
        $this->attend($four, 'LLLLPPPPPPPPPPPPPPPP');
        $five = $this->child('FiveLate', '0171000022');
        $this->attend($five, 'LLLLLPPPPPPPPPPPPPPP');

        $this->assertArrayNotHasKey('late_arrivals', $this->flagsByCode($four));
        $this->assertSame('info', $this->flagsByCode($five)['late_arrivals']['severity']);
    }

    public function test_the_attendance_window_is_the_last_n_school_days_and_holidays_are_not_school_days(): void
    {
        $student = $this->child('Window');
        // 40 days: the first 10 are all absent, then 30 days of presence. Only the last 30 school days count.
        $this->attend($student, str_repeat('A', 10).str_repeat('P', 30));
        $this->assertArrayNotHasKey('low_attendance', $this->flagsByCode($student), 'old absences fall out of the window');

        $holiday = $this->child('OnHoliday', '0171000031');
        $this->attend($holiday, 'PPPPPPPPPPPPPPPPPPPPHHHHHHHHHH');     // a holiday run does not count against attendance
        $this->assertArrayNotHasKey('low_attendance', $this->flagsByCode($holiday));
    }

    public function test_fee_due_fires_above_the_limit_and_escalates_above_the_critical_limit(): void
    {
        $exactly = $this->child('Exactly5000', '0171000041');
        $this->assignment(5000, $exactly);
        $over = $this->child('Over5000', '0171000042');
        $this->assignment(5000.01, $over);
        $edge = $this->child('Exactly20000', '0171000043');
        $this->assignment(20000, $edge);
        $big = $this->child('Over20000', '0171000044');
        $this->assignment(20000.01, $big);

        $this->assertArrayNotHasKey('fee_due', $this->flagsByCode($exactly));
        $this->assertSame('warning', $this->flagsByCode($over)['fee_due']['severity']);
        $this->assertSame('warning', $this->flagsByCode($edge)['fee_due']['severity']);
        $this->assertSame('critical', $this->flagsByCode($big)['fee_due']['severity']);
    }

    public function test_paying_the_fee_clears_the_flag_and_the_figure_is_the_fee_services_own(): void
    {
        $student = $this->child('Payer');
        $assignment = $this->assignment(9000, $student);
        $this->assertArrayHasKey('fee_due', $this->flagsByCode($student));

        $this->pay($assignment, 4000);                                  // 5000 left = exactly the limit

        $this->assertArrayNotHasKey('fee_due', $this->flagsByCode($student));
    }

    public function test_fee_overdue_fires_more_than_the_limit_of_days_after_the_due_date(): void
    {
        $thirty = $this->child('Thirty', '0171000051');
        $this->assignment(100, $thirty, );
        $late30 = $this->child('Late30', '0171000052');
        $late31 = $this->child('Late31', '0171000053');
        $late91 = $this->child('Late91', '0171000054');

        foreach ([[$late30, 30], [$late31, 31], [$late91, 91]] as [$student, $days]) {
            $master = $this->master(100, ['due_date' => today()->subDays($days)->toDateString()]);
            app(\Modules\Fees\Services\FeeService::class)->assignToStudent($master, $student->id);
        }

        $this->assertArrayNotHasKey('fee_overdue', $this->flagsByCode($thirty), 'no due date: never overdue');
        $this->assertArrayNotHasKey('fee_overdue', $this->flagsByCode($late30), 'exactly 30 days is not MORE than 30');
        $this->assertSame('warning', $this->flagsByCode($late31)['fee_overdue']['severity']);
        $this->assertSame('critical', $this->flagsByCode($late91)['fee_overdue']['severity']);
        $this->assertSame(today()->subDays(31)->toDateString(), $this->flagsByCode($late31)['fee_overdue']['since']->toDateString());
    }

    public function test_money_flags_are_withheld_from_a_viewer_who_may_not_see_fees(): void
    {
        $student = $this->child('Owes');
        $this->assignment(30000, $student);

        $this->assertArrayHasKey('fee_due', $this->flagsByCode($student, includeFees: true));
        $this->assertArrayNotHasKey('fee_due', $this->flagsByCode($student, includeFees: false));
    }

    public function test_failed_subjects_fire_at_the_limit_and_a_failed_result_alone_flags_once(): void
    {
        $one = $this->child('FailsOne', '0171000061');
        $this->sitExam($one, 'Mid Term', ['Maths' => 30, 'English' => 70, 'Science' => 80]);
        $two = $this->child('FailsTwo', '0171000062');
        $this->sitExam($two, 'Mid Term', ['Maths' => 30, 'English' => 39, 'Science' => 80]);
        $four = $this->child('FailsFour', '0171000063');
        $this->sitExam($four, 'Mid Term', ['Maths' => 1, 'English' => 2, 'Science' => 3, 'History' => 4, 'Art' => 90]);
        $passes = $this->child('Passes', '0171000064');
        $this->sitExam($passes, 'Mid Term', ['Maths' => 40, 'English' => 70]);                  // exactly the pass mark passes

        $oneFlags = $this->flagsByCode($one);
        $this->assertArrayNotHasKey('failed_subjects', $oneFlags, 'one failed subject is below the limit of two');
        $this->assertArrayHasKey('failed_result', $oneFlags, 'but the result itself is a fail');

        $twoFlags = $this->flagsByCode($two);
        $this->assertSame('warning', $twoFlags['failed_subjects']['severity']);
        $this->assertArrayNotHasKey('failed_result', $twoFlags, 'the same failure is not flagged twice');

        $this->assertSame('critical', $this->flagsByCode($four)['failed_subjects']['severity']);
        $this->assertSame([], $this->flagsByCode($passes));
    }

    public function test_only_the_latest_exam_counts(): void
    {
        $student = $this->child('Improved');
        $this->sitExam($student, 'Term 1', ['Maths' => 1, 'English' => 2, 'Science' => 3]);
        $this->assertArrayHasKey('failed_subjects', $this->flagsByCode($student));

        $this->sitExam($student, 'Term 2', ['Maths' => 80, 'English' => 90, 'Science' => 85]);

        $this->assertSame([], $this->flagsByCode($student), 'they passed the latest exam');
    }

    public function test_low_behaviour_points_fire_below_minus_the_limit(): void
    {
        $bad = BehaviourType::query()->create(['title' => 'Fight', 'point' => -5, 'is_active' => true]);
        $worse = BehaviourType::query()->create(['title' => 'Bullying', 'point' => -16, 'is_active' => true]);
        $good = BehaviourType::query()->create(['title' => 'Helpful', 'point' => 3, 'is_active' => true]);

        $record = fn ($student, $type, $daysAgo = 3) => BehaviourRecord::query()->create([
            'student_id' => $student->id, 'behaviour_type_id' => $type->id,
            'incident_date' => today()->subDays($daysAgo)->toDateString(), 'points' => $type->point,
        ]);

        $five = $this->child('MinusFive', '0171000071');
        $record($five, $bad);                                              // -5 is exactly the limit
        $six = $this->child('MinusSix', '0171000072');
        $record($six, $bad);
        $record($six, $bad);                                               // -10
        $offset = $this->child('Offset', '0171000073');
        $record($offset, $bad);
        $record($offset, $bad);
        $record($offset, $good);
        $record($offset, $good);                                           // -10 + 6 = -4
        $critical = $this->child('Critical', '0171000074');
        $record($critical, $worse);                                        // -16 is below -15
        $old = $this->child('LongAgo', '0171000075');
        $record($old, $worse, 200);                                        // outside the 90-day window

        $this->assertArrayNotHasKey('low_behaviour', $this->flagsByCode($five));
        $this->assertSame('warning', $this->flagsByCode($six)['low_behaviour']['severity']);
        $this->assertArrayNotHasKey('low_behaviour', $this->flagsByCode($offset));
        $this->assertSame('critical', $this->flagsByCode($critical)['low_behaviour']['severity']);
        $this->assertArrayNotHasKey('low_behaviour', $this->flagsByCode($old));
    }

    public function test_a_due_meeting_follow_up_flags_the_student_without_naming_the_meeting(): void
    {
        $student = $this->child('FollowMe');
        $other = $this->child('Fine', '0171000081');
        $row = fn ($studentId, $date, $done) => \DB::table('student_meetings')->insert([
            'student_id' => $studentId, 'meeting_on' => today()->subDays(10)->toDateString(), 'kind' => 'counselling',
            'summary' => 'SECRET CONTENT', 'follow_up_on' => $date, 'follow_up_done' => $done, 'is_confidential' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $row($student->id, today()->subDays(2)->toDateString(), false);
        $row($other->id, today()->addDay()->toDateString(), false);        // not due yet
        $row($other->id, today()->subDays(2)->toDateString(), true);       // done

        $flags = $this->flagsByCode($student);

        $this->assertSame('warning', $flags['follow_up']['severity']);
        $this->assertStringNotContainsString('SECRET', $flags['follow_up']['detail']);
        $this->assertArrayNotHasKey('follow_up', $this->flagsByCode($other));
    }

    public function test_changing_a_threshold_takes_effect(): void
    {
        $student = $this->child('Borderline');
        $this->attend($student, 'PPPAPPPAPPPAPPPAPPPA');                      // 75 %
        $this->assertArrayNotHasKey('low_attendance', $this->flagsByCode($student));

        $this->put(route('academic.risk.settings.update'), $this->settingsForm(['attendance_below' => 80]))
            ->assertRedirect(route('academic.risk.settings'));

        $this->assertArrayHasKey('low_attendance', $this->flagsByCode($student), 'raising the limit to 80 % flags 75 %');

        $this->post(route('academic.risk.settings.reset'))->assertRedirect();
        $this->assertArrayNotHasKey('low_attendance', $this->flagsByCode($student));
        $this->assertSame(75.0, (float) app(RiskSettings::class)->all()['attendance_below']);
    }

    public function test_the_settings_form_refuses_an_impossible_critical_limit_and_needs_the_permission(): void
    {
        $this->put(route('academic.risk.settings.update'), $this->settingsForm(['attendance_below' => 60, 'attendance_critical_below' => 70]))
            ->assertSessionHasErrors('attendance_critical_below');
        $this->put(route('academic.risk.settings.update'), $this->settingsForm(['absent_streak' => 5, 'absent_streak_critical' => 4]))
            ->assertSessionHasErrors('absent_streak_critical');
        $this->put(route('academic.risk.settings.update'), $this->settingsForm(['attendance_below' => 'abc']))
            ->assertSessionHasErrors('attendance_below');
        $this->assertSame(75.0, (float) app(RiskSettings::class)->all()['attendance_below'], 'nothing was saved');

        $this->get(route('academic.risk.settings'))->assertOk()->assertSee('attendance_below', false);

        $this->actingAsRole('teacher');
        $this->get(route('academic.risk.settings'))->assertForbidden();
        $this->put(route('academic.risk.settings.update'), $this->settingsForm())->assertForbidden();
        $this->post(route('academic.risk.settings.reset'))->assertForbidden();
    }

    public function test_the_at_risk_page_lists_filters_searches_exports_and_prints(): void
    {
        $placement = $this->classAndSection();
        $skipper = $this->child('Skipper One', '0171000091');
        $this->attend($skipper, str_repeat('P', 13).str_repeat('A', 7));      // critical streak (+ low attendance)
        $owes = $this->child('Owes Money', '0171000092');
        $this->assignment(6000, $owes);                                       // warning
        $fine = $this->child('All Fine', '0171000093');
        $this->attend($fine, str_repeat('P', 20));

        $page = $this->get(route('academic.risk.index'));
        $page->assertOk()->assertSee('Skipper One')->assertSee('Owes Money')->assertDontSee('All Fine');
        $this->assertSame(['Skipper One', 'Owes Money'], collect($page->viewData('rows')->items())->pluck('name')->all(), 'worst first');

        $this->get(route('academic.risk.index', ['severity' => 'critical']))->assertSee('Skipper One')->assertDontSee('Owes Money');
        $this->get(route('academic.risk.index', ['flag' => 'fee_due']))->assertSee('Owes Money')->assertDontSee('Skipper One');
        $this->get(route('academic.risk.index', ['q' => 'Owes']))->assertSee('Owes Money')->assertDontSee('Skipper One');
        $this->get(route('academic.risk.index', ['class_id' => $placement['class_id'], 'section_id' => $placement['section_id']]))->assertSee('Skipper One');
        $this->get(route('academic.risk.index', ['class_id' => 999999]))->assertOk()->assertDontSee('Skipper One');
        $this->get(route('academic.risk.index', ['flag' => 'nonsense', 'severity' => 'x']))->assertOk();

        $csv = $this->get(route('academic.risk.export', 'csv'));
        $csv->assertOk();
        $this->assertStringContainsString('Skipper One', $csv->streamedContent());
        $this->get(route('academic.risk.export', 'excel'))->assertOk()->assertSee('Owes Money');
        $this->get(route('academic.risk.export', 'bogus'))->assertNotFound();
        $this->get(route('academic.risk.print'))->assertOk()->assertSee('Skipper One')->assertSee('Owes Money');
        $pdf = $this->get(route('academic.risk.print', ['format' => 'pdf']));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_the_at_risk_page_numbers_rows_across_pages_and_never_shows_fee_flags_to_a_viewer_without_fees_view(): void
    {
        foreach (range(1, 12) as $i) {
            $this->assignment(6000, $this->child('Debtor '.$i, '01720000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)));
        }

        $this->get(route('academic.risk.index', ['per_page' => 10, 'page' => 2]))->assertOk()->assertSeeInOrder(['11', '12']);

        $this->actingAsRole('teacher');
        $this->assertTrue(auth()->user()->can('students.view'));
        $page = $this->get(route('academic.risk.index'));
        $page->assertOk()->assertDontSee('Debtor 1')->assertSee(__('p10.fees_hidden_note'));
    }

    public function test_the_at_risk_page_costs_the_same_queries_for_a_few_students_as_for_many(): void
    {
        $seed = function (int $from, int $to) {
            foreach (range($from, $to) as $i) {
                $s = $this->child('Pupil '.$i, '0173'.str_pad((string) $i, 7, '0', STR_PAD_LEFT));
                $this->attend($s, 'PAPAPAPAPAPAPAPAPAPA');
                $this->assignment(7000, $s);
            }
        };
        // The admin shell (sidebar, licences) costs the same on every page; only the page's own queries are counted.
        $page = fn () => $this->queriesExcept('/sidebar_|qb_licenses/', fn () => $this->get(route('academic.risk.index'))->assertOk());

        $seed(1, 4);
        $few = $page();

        $seed(5, 40);
        $many = $page();

        $this->assertLessThanOrEqual(35, $many, "the page must stay bounded (few={$few}, many={$many})");
        $this->assertLessThanOrEqual($few + 2, $many, "ten times the students must not mean ten times the queries (few={$few}, many={$many})");

        $scan = $this->queries(fn () => app(StudentRiskService::class)->scan());
        $this->assertLessThanOrEqual(25, $scan, 'one aggregate pass per flag');
    }

    public function test_the_profile_partial_shows_chips_for_a_flagged_student_and_nothing_for_a_clean_one(): void
    {
        $skipper = $this->child('Skipper');
        $this->attend($skipper, str_repeat('P', 13).str_repeat('A', 7));
        $clean = $this->child('Clean', '0171000095');
        $this->attend($clean, str_repeat('P', 20));

        $html = view('academiccore::students.profile.partials.risk', ['student' => $skipper])->render();
        $this->assertStringContainsString('p10-chip is-critical', $html);
        $this->assertStringContainsString(__('p10.flag_absent_streak'), $html);

        $quiet = view('academiccore::students.profile.partials.risk', ['student' => $clean])->render();
        $this->assertSame('', trim((string) preg_replace('/<style.*?<\/style>/s', '', $quiet)), 'a student with no flags gets no banner');
        $this->assertStringContainsString(__('p10.no_flags'), view('academiccore::students.profile.partials.risk', ['student' => $clean, 'showEmpty' => true])->render());
    }

    public function test_the_at_risk_page_is_forbidden_without_students_view(): void
    {
        $this->actingAsRole('driver');
        $this->get(route('academic.risk.index'))->assertForbidden();
        $this->get(route('academic.risk.print'))->assertForbidden();
        $this->get(route('academic.risk.export', 'csv'))->assertForbidden();
    }

    /** @return array<string,mixed> a complete, valid settings form (defaults), with overrides */
    private function settingsForm(array $over = []): array
    {
        return $over + RiskSettings::DEFAULTS;
    }
}
