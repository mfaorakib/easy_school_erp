<?php

namespace Modules\Timetable\Tests\Feature;

use App\Core\Support\Context;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;
use Modules\Access\Models\ActivityLog;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Foundation\Models\AcademicYear;
use Modules\HumanResource\Models\Staff;
use Modules\Leave\Models\LeaveApplication;
use Modules\Leave\Models\LeaveType;
use Modules\Timetable\Models\ClassPeriod;
use Modules\Timetable\Models\ProxyClass;
use Modules\Timetable\Models\TimetableEntry;
use Modules\Timetable\Services\ProxyService;
use Tests\TestCase;

/**
 * Proxy (substitute) classes: the board with its "only free teachers" list, validation, the log with
 * its Trash, mark-as-taken, the report, the effective routines, the notification and permissions.
 *
 * Fixture (a Monday in the future unless said otherwise):
 *   T1  on approved leave that Monday; classes E1 (A, P1) and E2 (B, P2)
 *   T2  has a class of their own at P1 (C), free at P2
 *   T3  marked absent in the staff attendance; no classes
 *   T4  free all day
 *   T7  not away unless the admin adds them by hand; class E6 (D, P1)
 */
class ProxyClassTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Carbon $monday;

    private Carbon $pastMonday;

    private Subject $subject;

    /** @var array<string, Section> */
    private array $sections = [];

    /** @var array<int, ClassPeriod> */
    private array $periods = [];

    private Staff $t1;

    private Staff $t2;

    private Staff $t3;

    private Staff $t4;

    private Staff $t7;

    private TimetableEntry $e1;

    private TimetableEntry $e2;

    private TimetableEntry $e3;

    private TimetableEntry $e6;

    private int $classId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();

        // A wide academic year so a past and a future Monday both sit inside it.
        AcademicYear::query()->where('is_active', true)->update([
            'start_date' => now()->subYear()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
        ]);
        Context::flush();

        $this->admin = $this->actingAsRole('super-admin');
        $this->monday = now()->startOfDay()->next(Carbon::MONDAY);
        $this->pastMonday = now()->startOfDay()->previous(Carbon::MONDAY);

        $this->classId = $this->classAndSection()['class_id'];
        foreach (['A', 'B', 'C', 'D'] as $name) {
            $this->sections[$name] = Section::query()->firstOrCreate(['name' => $name], ['is_active' => true]);
        }
        $this->subject = Subject::create(['name' => 'Math', 'type' => 'theory', 'is_active' => true]);
        foreach ([1, 2, 3] as $n) {
            $this->periods[$n] = ClassPeriod::create([
                'name' => "P$n", 'start_time' => sprintf('%02d:00', 7 + $n), 'end_time' => sprintf('%02d:45', 7 + $n),
                'position' => $n, 'is_active' => true,
            ]);
        }

        $this->t1 = $this->teacher('Tamanna One');
        $this->t2 = $this->teacher('Tarek Two');
        $this->t3 = $this->teacher('Tania Three');
        $this->t4 = $this->teacher('Tahmid Four');
        $this->t7 = $this->teacher('Taslima Seven');

        $this->e1 = $this->entry($this->t1, 'A', 1);
        $this->e2 = $this->entry($this->t1, 'B', 2);
        $this->e3 = $this->entry($this->t2, 'C', 1);
        $this->e6 = $this->entry($this->t7, 'D', 1);

        $this->approvedLeave($this->t1, $this->monday);
        StaffAttendance::create(['staff_id' => $this->t3->id, 'date' => $this->monday->toDateString(), 'status' => 'A']);
    }

    // ---- fixture helpers -----------------------------------------------------------------------

    private function teacher(string $name, bool $teacherRole = true): Staff
    {
        $user = User::create([
            'name' => $name, 'username' => 'u'.uniqid(), 'password' => bcrypt('secret-pass'), 'is_active' => true,
        ]);
        if ($teacherRole) {
            $user->assignRole('teacher');
        }

        return Staff::create(['user_id' => $user->id, 'full_name' => $name, 'is_active' => true]);
    }

    private function entry(Staff $teacher, string $section, int $period, string $day = 'monday'): TimetableEntry
    {
        return TimetableEntry::create([
            'class_id' => $this->classId, 'section_id' => $this->sections[$section]->id, 'day' => $day,
            'class_period_id' => $this->periods[$period]->id, 'subject_id' => $this->subject->id, 'teacher_id' => $teacher->id,
        ]);
    }

    private function approvedLeave(Staff $staff, Carbon $date): void
    {
        $type = LeaveType::firstOrCreate(['name' => 'Casual'], ['days_allowed' => 10, 'is_active' => true]);
        LeaveApplication::create([
            'staff_id' => $staff->id, 'leave_type_id' => $type->id, 'from_date' => $date->toDateString(),
            'to_date' => $date->toDateString(), 'days' => 1, 'status' => 'approved',
        ]);
    }

    /** A proxy straight in the database (a fixture, not the board). */
    private function proxy(TimetableEntry $entry, Staff $substitute, ?Carbon $date = null, array $extra = []): ProxyClass
    {
        return ProxyClass::create($extra + [
            'date' => ($date ?? $this->monday)->toDateString(),
            'timetable_entry_id' => $entry->id, 'class_id' => $entry->class_id, 'section_id' => $entry->section_id,
            'class_period_id' => $entry->class_period_id, 'subject_id' => $entry->subject_id,
            'absent_teacher_id' => $entry->teacher_id, 'substitute_teacher_id' => $substitute->id,
            'reason' => 'leave', 'status' => 'assigned',
        ]);
    }

    private function saveBoard(array $rows, ?Carbon $date = null, array $extra = [], array $more = [])
    {
        return $this->post(route('timetable.proxy.board.save'), [
            'date' => ($date ?? $this->monday)->toDateString(), 'extra' => $extra, 'rows' => $rows,
        ] + $more);
    }

    private function row(Staff $substitute, string $reason = 'leave', ?string $notes = null): array
    {
        return ['substitute_id' => $substitute->id, 'reason' => $reason, 'notes' => $notes];
    }

    private function optionsFor(array $board, TimetableEntry $entry): array
    {
        foreach ($board['groups'] as $g) {
            foreach ($g['rows'] as $r) {
                if ($r['entry']->id === $entry->id) {
                    return array_keys($r['options']);
                }
            }
        }

        $this->fail('entry '.$entry->id.' is not on the board');
    }

    private function ids($paginator): array
    {
        return array_map('intval', $paginator->getCollection()->pluck('id')->all());
    }

    // ---- the board: who is away, who is free -------------------------------------------------------

    public function test_board_lists_the_away_teachers_and_only_free_substitutes(): void
    {
        $board = app(ProxyService::class)->board($this->monday, [$this->t7->id]);

        $names = collect($board['groups'])->map(fn ($g) => $g['staff']->id)->all();
        $this->assertContains($this->t1->id, $names, 'approved leave');
        $this->assertContains($this->t7->id, $names, 'added by hand');
        $this->assertNotContains($this->t3->id, $names, 'away but with no classes: only a footnote');
        $this->assertContains('Tania Three', $board['idle']);

        // E1 is T1's P1 class. T2 has a class of their own then, T3 is absent, T1/T7 are away.
        $this->assertSame([$this->t4->id], $this->optionsFor($board, $this->e1));
        // E2 is P2: T2 is free then.
        $this->assertEqualsCanonicalizing([$this->t2->id, $this->t4->id], $this->optionsFor($board, $this->e2));

        // Someone already covering another class in that period drops out of the list.
        $this->proxy($this->e1, $this->t4);
        $again = app(ProxyService::class)->board($this->monday, [$this->t7->id]);
        $this->assertSame([], $this->optionsFor($again, $this->e6), 'nobody is free for T7 at P1 any more');
        $this->assertContains($this->t4->id, $this->optionsFor($again, $this->e2), 'but T4 is still free at P2');

        // The page shows the same, with a workload hint in each option.
        $this->get(route('timetable.proxy.board', ['date' => $this->monday->toDateString()]))
            ->assertOk()->assertSee('Tarek Two')->assertSee('free today');
    }

    public function test_the_board_hint_orders_the_least_used_teacher_first(): void
    {
        // T2 already covered a class this month, T4 did not.
        $this->proxy($this->entry($this->t7, 'A', 3), $this->t2);

        $board = app(ProxyService::class)->board($this->monday);

        $this->assertSame([$this->t4->id, $this->t2->id], $this->optionsFor($board, $this->e2));
    }

    public function test_board_saves_several_rows_in_one_submit(): void
    {
        $this->saveBoard([
            $this->e1->id => $this->row($this->t4, 'leave', 'Covering maths'),
            $this->e2->id => $this->row($this->t2),
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertSame(2, ProxyClass::count());
        $first = ProxyClass::where('class_period_id', $this->periods[1]->id)->first();
        $this->assertSame($this->t4->id, $first->substitute_teacher_id);
        $this->assertSame($this->t1->id, $first->absent_teacher_id);
        $this->assertSame($this->e1->subject_id, $first->subject_id);
        $this->assertSame('assigned', $first->status);
        $this->assertSame('Covering maths', $first->notes);
        $this->assertSame($this->admin->id, $first->recorded_by);
        $this->assertSame($this->monday->toDateString(), $first->date->toDateString());

        // Saved rows show as saved and can be changed: T4 takes P2 instead of T2.
        $this->saveBoard([$this->e2->id => $this->row($this->t4)])->assertSessionHasNoErrors();
        $this->assertSame($this->t4->id, ProxyClass::where('class_period_id', $this->periods[2]->id)->value('substitute_teacher_id'));
        $this->assertSame(2, ProxyClass::count());

        // ... and cancelled with the checkbox.
        $this->saveBoard([$this->e2->id => ['substitute_id' => null, 'cancel' => 1]])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', ProxyClass::where('class_period_id', $this->periods[2]->id)->value('status'));

        // A cancelled slot can be given to somebody again.
        $this->saveBoard([$this->e2->id => $this->row($this->t2)])->assertSessionHasNoErrors();
        $this->assertSame(1, ProxyClass::live()->where('class_period_id', $this->periods[2]->id)->count());
        $this->assertSame(3, ProxyClass::count());
    }

    public function test_a_past_date_can_be_recorded_straight_as_taken(): void
    {
        $this->saveBoard([$this->e1->id => $this->row($this->t4)], $this->pastMonday, [$this->t1->id], ['mark_taken' => 1])
            ->assertSessionHasNoErrors();

        $p = ProxyClass::first();
        $this->assertSame('taken', $p->status);
        $this->assertNotNull($p->taken_at);

        // A future date is never "already taken".
        $this->saveBoard([$this->e2->id => $this->row($this->t4)], $this->monday, [], ['mark_taken' => 1]);
        $this->assertSame('assigned', ProxyClass::where('class_period_id', $this->periods[2]->id)->value('status'));

        // A taken class is a record: the board does not change it.
        $this->saveBoard([$this->e1->id => $this->row($this->t2)], $this->pastMonday, [$this->t1->id])
            ->assertSessionHasErrors('rows.'.$this->e1->id.'.substitute_id');
        $this->assertSame($this->t4->id, $p->fresh()->substitute_teacher_id);
    }

    // ---- validation ----------------------------------------------------------------------------

    public function test_the_substitute_must_be_somebody_else_who_is_free(): void
    {
        $key = fn (TimetableEntry $e) => 'rows.'.$e->id.'.substitute_id';

        $this->saveBoard([$this->e1->id => $this->row($this->t1)])->assertSessionHasErrors($key($this->e1));      // the absent teacher
        $this->saveBoard([$this->e1->id => $this->row($this->t2)])->assertSessionHasErrors($key($this->e1));      // a class of their own at P1
        $this->saveBoard([$this->e1->id => $this->row($this->t3)])->assertSessionHasErrors($key($this->e1));      // marked absent
        $this->saveBoard([$this->e1->id => $this->row($this->t7)], extra: [$this->t7->id])->assertSessionHasErrors($key($this->e1)); // away by hand
        $this->saveBoard([$this->e1->id => ['substitute_id' => 999999, 'reason' => 'leave']])->assertSessionHasErrors($key($this->e1)); // not a teacher
        $this->assertSame(0, ProxyClass::count());

        // The same teacher cannot take two classes in one period in the same submit.
        $this->saveBoard([$this->e1->id => $this->row($this->t4), $this->e6->id => $this->row($this->t4)], extra: [$this->t7->id])
            ->assertSessionHasErrors($key($this->e6));
        $this->assertSame(0, ProxyClass::count(), 'one bad row saves nothing');

        $messages = session('errors')->get($key($this->e6));
        $this->assertStringContainsString('Tahmid Four', $messages[0]);
    }

    public function test_the_slot_must_be_scheduled_that_weekday_and_the_date_inside_the_year(): void
    {
        // E1 is a Monday class; the date is a Tuesday.
        $this->saveBoard([$this->e1->id => $this->row($this->t4)], $this->monday->copy()->addDay(), [$this->t1->id])
            ->assertSessionHasErrors('rows.'.$this->e1->id.'.substitute_id');

        $this->saveBoard([$this->e1->id => $this->row($this->t4)], now()->addYears(2)->next(Carbon::MONDAY), [$this->t1->id])
            ->assertSessionHasErrors('date');

        // A slot that was cleared from the timetable since the page was opened.
        $this->e2->delete();
        $this->saveBoard([$this->e2->id => $this->row($this->t4)])->assertSessionHasErrors('rows.'.$this->e2->id.'.substitute_id');

        $this->assertSame(0, ProxyClass::count());
    }

    public function test_reason_notes_and_date_are_bounded(): void
    {
        $this->saveBoard([$this->e1->id => ['substitute_id' => $this->t4->id, 'reason' => 'holiday']])
            ->assertSessionHasErrors('rows.'.$this->e1->id.'.reason');
        $this->saveBoard([$this->e1->id => ['substitute_id' => $this->t4->id, 'reason' => 'leave', 'notes' => str_repeat('x', 501)]])
            ->assertSessionHasErrors('rows.'.$this->e1->id.'.notes');
        $this->post(route('timetable.proxy.board.save'), ['date' => 'not-a-date', 'rows' => []])->assertSessionHasErrors('date');

        $this->assertSame(0, ProxyClass::count());
    }

    public function test_a_second_live_proxy_for_the_same_slot_and_date_is_refused_by_the_database(): void
    {
        $first = $this->proxy($this->e1, $this->t4);

        try {
            $this->proxy($this->e1, $this->t2);
            $this->fail('a duplicate live proxy must not be possible');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, ProxyClass::count());
        }

        // Once the first is cancelled (or trashed) the slot is free for a new one.
        $first->update(['status' => 'cancelled']);
        $this->assertNull(ProxyClass::find($first->id)->active_slot);
        $second = $this->proxy($this->e1, $this->t2);
        $this->assertNotNull($second->active_slot);

        // ... but the cancelled one cannot be switched back on beside it.
        try {
            $first->update(['status' => 'assigned']);
            $this->fail('two live proxies for one slot');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, ProxyClass::live()->where('class_period_id', $this->periods[1]->id)->count());
        }
    }

    // ---- the log: edit, cancel, trash --------------------------------------------------------------------

    public function test_edit_changes_the_substitute_only_to_a_free_teacher(): void
    {
        $p = $this->proxy($this->e1, $this->t4);

        $this->get(route('timetable.proxy.edit', $p))->assertOk()->assertSee('Tahmid Four');

        $this->put(route('timetable.proxy.update', $p), ['substitute_teacher_id' => $this->t2->id, 'reason' => 'leave'])
            ->assertSessionHasErrors('substitute_teacher_id');   // T2 has a class of their own at P1
        $this->put(route('timetable.proxy.update', $p), ['substitute_teacher_id' => $this->t1->id, 'reason' => 'leave'])
            ->assertSessionHasErrors('substitute_teacher_id');   // the absent teacher
        $this->put(route('timetable.proxy.update', $p), ['substitute_teacher_id' => $this->t4->id, 'reason' => 'bogus'])
            ->assertSessionHasErrors('reason');

        // Only the reason and notes: no clash with themselves.
        $this->put(route('timetable.proxy.update', $p), ['substitute_teacher_id' => $this->t4->id, 'reason' => 'training', 'notes' => 'Workshop'])
            ->assertSessionHasNoErrors()->assertRedirect(route('timetable.proxy.show', $p));
        $this->assertSame('training', $p->fresh()->reason);

        // A cancelled proxy is read-only.
        $this->post(route('timetable.proxy.cancel', $p))->assertSessionHas('status');
        $this->assertSame('cancelled', $p->fresh()->status);
        $this->put(route('timetable.proxy.update', $p), ['substitute_teacher_id' => $this->t4->id, 'reason' => 'leave'])
            ->assertSessionHasErrors('substitute_teacher_id');
    }

    public function test_the_log_is_filterable_paginated_numbered_and_searchable(): void
    {
        foreach (range(0, 24) as $i) {
            $this->proxy($this->e1, $i % 2 ? $this->t4 : $this->t2, $this->monday->copy()->addDays($i));
        }

        $this->get(route('timetable.proxy.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Showing 11–20 of 25');

        $filtered = $this->get(route('timetable.proxy.index', ['substitute_id' => $this->t4->id, 'per_page' => 50]))->assertOk()
            ->viewData('proxies');
        $this->assertSame(12, $filtered->total());

        $this->get(route('timetable.proxy.index', ['q' => 'Tahmid']))->assertOk()->assertViewHas('proxies', fn ($p) => $p->total() === 12);
        $this->get(route('timetable.proxy.index', [
            'from' => $this->monday->toDateString(), 'to' => $this->monday->copy()->addDays(4)->toDateString(),
        ]))->assertViewHas('proxies', fn ($p) => $p->total() === 5);
        $this->get(route('timetable.proxy.index', ['status' => 'taken']))->assertViewHas('proxies', fn ($p) => $p->total() === 0);
        $this->get(route('timetable.proxy.index', ['reason' => 'leave', 'absent_id' => $this->t1->id]))->assertViewHas('proxies', fn ($p) => $p->total() === 25);
    }

    public function test_proxies_follow_the_trash_lifecycle_and_are_logged(): void
    {
        $a = $this->proxy($this->e1, $this->t4);
        $b = $this->proxy($this->e2, $this->t4);

        $this->delete(route('timetable.proxy.destroy', $a))->assertRedirect();
        $this->assertSoftDeleted($a);
        $this->assertNull($a->fresh()->active_slot);

        $this->get(route('timetable.proxy.index'))->assertOk()
            ->assertViewHas('proxies', fn ($p) => ! in_array($a->id, $this->ids($p)) && in_array($b->id, $this->ids($p)));
        $this->get(route('timetable.proxy.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('proxies', fn ($p) => in_array($a->id, $this->ids($p)) && ! in_array($b->id, $this->ids($p)));

        $this->post(route('timetable.proxy.restore', $a->id))->assertSessionHas('status');
        $this->assertNotSoftDeleted($a);
        $this->assertNotNull($a->fresh()->active_slot, 'a restored proxy counts again');

        // Not trashed -> no force delete.
        $this->delete(route('timetable.proxy.force', $a->id))->assertSessionHas('error');
        $this->delete(route('timetable.proxy.destroy', $a));
        $this->delete(route('timetable.proxy.force', $a->id))->assertSessionHas('status');
        $this->assertNull(ProxyClass::withTrashed()->find($a->id));

        // Bulk.
        $this->post(route('timetable.proxy.bulk'), ['action' => 'delete', 'ids' => [$b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($b);
        $this->post(route('timetable.proxy.bulk'), ['action' => 'restore', 'ids' => [$b->id]]);
        $this->assertNotSoftDeleted($b);
        $this->post(route('timetable.proxy.bulk'), ['action' => 'delete', 'ids' => [$b->id]]);
        $this->post(route('timetable.proxy.bulk'), ['action' => 'force', 'ids' => [$b->id]]);
        $this->assertNull(ProxyClass::withTrashed()->find($b->id));
        $this->post(route('timetable.proxy.bulk'), ['action' => 'delete'])->assertSessionHasErrors('ids');

        // Everything above is in the activity log.
        $actions = ActivityLog::pluck('action')->unique()->all();
        foreach (['proxy_class.created', 'proxy_class.trashed', 'proxy_class.deleted', 'proxy_class.restored'] as $action) {
            $this->assertContains($action, $actions);
        }
    }

    public function test_a_trashed_proxy_cannot_come_back_beside_a_live_one_for_the_same_slot(): void
    {
        $old = $this->proxy($this->e1, $this->t4);
        $old->delete();
        $this->proxy($this->e1, $this->t2 /* cannot, T2 is busy - the fixture does not check */);

        $this->post(route('timetable.proxy.restore', $old->id))->assertSessionHas('error');
        $this->assertSoftDeleted($old);

        $this->post(route('timetable.proxy.bulk'), ['action' => 'restore', 'ids' => [$old->id]])->assertSessionHas('error');
        $this->assertSoftDeleted($old);
    }

    // ---- mark as taken -------------------------------------------------------------------------------------

    public function test_the_admin_or_the_substitute_themselves_can_mark_a_class_as_taken(): void
    {
        $mine = $this->proxy($this->e1, $this->t4, $this->pastMonday);
        $other = $this->proxy($this->e2, $this->t2, $this->pastMonday);

        // The substitute teacher (timetable.view only) may mark their OWN row.
        $this->actingAs($this->t4->user);
        $this->post(route('timetable.proxy.taken', $other))->assertForbidden();
        $this->assertSame('assigned', $other->fresh()->status);

        $this->post(route('timetable.proxy.taken', $mine))->assertSessionHas('status');
        $this->assertSame('taken', $mine->fresh()->status);
        $this->assertNotNull($mine->fresh()->taken_at);

        // ... but cannot touch anything else on the log.
        $this->get(route('timetable.proxy.index'))->assertOk();
        $this->post(route('timetable.proxy.cancel', $other))->assertForbidden();
        $this->get(route('timetable.proxy.edit', $other))->assertForbidden();

        // A taken class is not "taken" a second time; a class of the future cannot be taken yet.
        $this->post(route('timetable.proxy.taken', $mine))->assertSessionHas('error');
        $future = $this->proxy($this->e2, $this->t4);
        $this->actingAs($this->admin);
        $this->post(route('timetable.proxy.taken', $future))->assertSessionHas('error');
        $this->assertSame('assigned', $future->fresh()->status);

        // The admin can mark anybody's.
        $this->post(route('timetable.proxy.taken', $other))->assertSessionHas('status');
        $this->assertSame('taken', $other->fresh()->status);
    }

    // ---- report + the read API ---------------------------------------------------------------------------------

    private function reportFixture(): void
    {
        // T4 covers three classes (two taken), T2 one; T1's classes were covered four times, T7's none.
        $this->proxy($this->e1, $this->t4, $this->monday, ['status' => 'taken', 'taken_at' => now()]);
        $this->proxy($this->e2, $this->t4, $this->monday, ['status' => 'taken', 'taken_at' => now()]);
        $this->proxy($this->e1, $this->t4, $this->monday->copy()->addWeek());
        $this->proxy($this->e2, $this->t2, $this->monday->copy()->addWeek());
        // Cancelled and trashed ones do not count.
        $this->proxy($this->e1, $this->t4, $this->monday->copy()->addWeeks(2), ['status' => 'cancelled']);
        $this->proxy($this->e2, $this->t4, $this->monday->copy()->addWeeks(2))->delete();
    }

    public function test_the_report_counts_given_received_and_taken_per_teacher(): void
    {
        $this->reportFixture();
        $report = app(ProxyService::class)->report($this->monday, $this->monday->copy()->addWeeks(3));

        $byId = $report['rows']->keyBy(fn ($r) => $r['staff']->id);
        $this->assertSame(3, $byId[$this->t4->id]['given']);
        $this->assertSame(2, $byId[$this->t4->id]['taken']);
        $this->assertSame(0, $byId[$this->t4->id]['received']);
        $this->assertSame(1, $byId[$this->t2->id]['given']);
        $this->assertSame(4, $byId[$this->t1->id]['received']);
        $this->assertSame(0, $byId[$this->t1->id]['given']);
        $this->assertSame(-4, $byId[$this->t1->id]['net']);
        $this->assertSame(75.0, $byId[$this->t4->id]['share']);
        $this->assertSame(['given' => 2, 'received' => 0], $byId[$this->t4->id]['classes']['Test Class A']);
        $this->assertSame(['given' => 1, 'received' => 0], $byId[$this->t4->id]['classes']['Test Class B']);

        $this->assertSame(['given' => 4, 'taken' => 2, 'received' => 4], $report['totals']);
        $this->assertSame($this->t4->id, $report['hint']['top']['staff']->id);
        $this->assertSame(0.8, $report['hint']['average']);   // 4 covered classes over the 5 teachers
        $this->assertSame(3, $report['hint']['never']);       // T1, T3 and T7 never covered anyone

        // Only teachers with activity unless asked for everyone.
        $this->assertFalse($byId->has($this->t7->id));
        $all = app(ProxyService::class)->report($this->monday, $this->monday->copy()->addWeeks(3), false)['rows']->keyBy(fn ($r) => $r['staff']->id);
        $this->assertTrue($all->has($this->t7->id));
    }

    public function test_the_report_pages_print_and_export(): void
    {
        $this->reportFixture();
        $q = ['from' => $this->monday->toDateString(), 'to' => $this->monday->copy()->addWeeks(3)->toDateString()];

        $this->get(route('timetable.proxy.report', $q))->assertOk()->assertSee('Tahmid Four')->assertSee('Covers the most');
        $this->get(route('timetable.proxy.report', $q + ['all' => 1, 'per_page' => 10]))->assertOk()->assertSee('Taslima Seven');
        $this->get(route('timetable.proxy.report.print', $q))->assertOk()->assertSee('Tahmid Four')->assertSee('Proxy report');

        $csv = $this->get(route('timetable.proxy.report.export', ['format' => 'csv'] + $q))->assertOk();
        $this->assertStringContainsString('Tahmid Four', $csv->streamedContent());
        $this->get(route('timetable.proxy.report.export', ['format' => 'zip'] + $q))->assertNotFound();

        $log = $this->get(route('timetable.proxy.export', ['format' => 'csv'] + $q))->assertOk();
        $this->assertStringContainsString('Tahmid Four', $log->streamedContent());
    }

    public function test_the_report_and_the_log_can_be_downloaded_as_pdf(): void
    {
        $this->reportFixture();
        $q = ['from' => $this->monday->toDateString(), 'to' => $this->monday->copy()->addWeeks(3)->toDateString()];

        $this->get(route('timetable.proxy.report.print', $q + ['format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('timetable.proxy.export', ['format' => 'pdf'] + $q))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_summary_for_gives_a_teacher_their_numbers_and_the_scopes_filter(): void
    {
        $this->reportFixture();
        $summary = app(ProxyService::class)->summaryFor($this->t4->id, $this->monday, $this->monday->copy()->addWeeks(3), 2);

        $this->assertSame(3, $summary['given']);
        $this->assertSame(2, $summary['taken']);
        $this->assertSame(0, $summary['received']);
        $this->assertCount(2, $summary['recent']);
        $this->assertSame('given', $summary['recent']->first()->role);
        $this->assertSame(4, app(ProxyService::class)->summaryFor($this->t1->id)['received']);
        $this->assertSame('received', app(ProxyService::class)->summaryFor($this->t1->id)['recent']->first()->role);

        $this->assertSame(3, ProxyClass::givenBy($this->t4->id)->count());
        $this->assertSame(4, ProxyClass::receivedBy($this->t1->id)->count());
        $this->assertSame(4, ProxyClass::between($this->monday, $this->monday->copy()->addWeek())->count());
        $this->assertSame(2, ProxyClass::between($this->monday, $this->monday)->count());
        $this->assertSame(2, ProxyClass::live()->between($this->monday->copy()->addWeek())->count());
    }

    // ---- effective routines -------------------------------------------------------------------------------------

    public function test_the_teacher_routine_marks_covered_slots_and_adds_the_proxy_periods_taken(): void
    {
        $this->proxy($this->e1, $this->t4);                              // T4 covers T1's P1 on Monday
        $this->proxy($this->e2, $this->t2, $this->monday->copy()->addWeek());   // next week: not in this week's routine

        // Without a date nothing changes.
        $this->get(route('timetable.teacher', ['teacher_id' => $this->t1->id]))->assertOk()->assertDontSee('Covered by');

        $with = $this->get(route('timetable.teacher', ['teacher_id' => $this->t1->id, 'date' => $this->monday->toDateString()]))
            ->assertOk()->assertSee('Covered by Tahmid Four');
        $this->assertSame(1, substr_count($with->getContent(), 'Covered by'), 'only that week');

        $this->get(route('timetable.teacher', ['teacher_id' => $this->t4->id, 'date' => $this->monday->toDateString()]))
            ->assertOk()->assertSee('Proxy for Tamanna One');
        $this->get(route('timetable.teacher', ['teacher_id' => $this->t4->id, 'date' => $this->monday->copy()->addWeeks(3)->toDateString()]))
            ->assertOk()->assertDontSee('Proxy for');

        $grid = app(ProxyService::class)->overlayTeacherWeek(
            app(\Modules\Timetable\Services\TimetableService::class)->teacherGrid($this->t4->id), $this->t4->id, $this->monday
        );
        $this->assertCount(1, $grid['extra'][$this->periods[1]->id.'|monday']);
        $this->assertSame('saturday', array_key_first($grid['dates']));
        $this->assertSame('thursday', array_key_last($grid['dates']));
    }

    public function test_the_class_routine_shows_who_really_took_the_class_that_week(): void
    {
        $this->proxy($this->e1, $this->t4);
        $q = ['class_id' => $this->classId, 'section_id' => $this->sections['A']->id];

        $this->get(route('timetable.routine', $q))->assertOk()->assertDontSee('Covered by');
        $this->get(route('timetable.routine', $q + ['date' => $this->monday->toDateString()]))->assertOk()->assertSee('Covered by Tahmid Four');
        $this->get(route('timetable.routine', $q + ['date' => $this->monday->copy()->addWeeks(2)->toDateString()]))->assertOk()->assertDontSee('Covered by');
        // A malformed date is ignored, not an error.
        $this->get(route('timetable.routine', $q + ['date' => 'garbage']))->assertOk();
    }

    // ---- notification --------------------------------------------------------------------------------------------

    public function test_the_substitute_is_notified_once_in_their_own_language(): void
    {
        $this->t4->user->update(['locale' => 'bn']);

        $this->saveBoard([
            $this->e1->id => $this->row($this->t4),
            $this->e2->id => $this->row($this->t4),
        ])->assertSessionHasNoErrors();

        $notes = $this->t4->user->fresh()->notifications;
        $this->assertCount(1, $notes, 'two periods, one notification');
        $this->assertSame(__('p6.notif_assigned_many', ['n' => 2], 'bn'), $notes->first()->data['title']);
        $this->assertStringContainsString('Tamanna One', $notes->first()->data['body']);
        $this->assertStringContainsString(route('timetable.proxy.index', [], false), $notes->first()->data['url']);
        $this->assertCount(0, $this->t2->user->notifications, 'nobody else is told');

        // Changing the substitute tells the new one.
        $this->saveBoard([$this->e2->id => $this->row($this->t2)])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->t2->user->fresh()->notifications);
        $this->assertSame(__('p6.notif_assigned_one', [], 'en'), $this->t2->user->fresh()->notifications->first()->data['title']);

        // Nothing changed, nothing sent.
        $this->saveBoard([$this->e1->id => $this->row($this->t4)])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->t4->user->fresh()->notifications);
    }

    // ---- permissions ---------------------------------------------------------------------------------------------

    public function test_a_teacher_may_look_but_not_assign_edit_or_delete(): void
    {
        $p = $this->proxy($this->e1, $this->t4);
        $this->actingAs($this->t2->user);   // teacher role: timetable.view only

        $this->get(route('timetable.proxy.index'))->assertOk();
        $this->get(route('timetable.proxy.show', $p))->assertOk();
        $this->get(route('timetable.proxy.report'))->assertOk();

        $this->get(route('timetable.proxy.board'))->assertForbidden();
        $this->saveBoard([$this->e2->id => $this->row($this->t4)])->assertForbidden();
        $this->get(route('timetable.proxy.edit', $p))->assertForbidden();
        $this->put(route('timetable.proxy.update', $p), ['substitute_teacher_id' => $this->t2->id, 'reason' => 'leave'])->assertForbidden();
        $this->post(route('timetable.proxy.cancel', $p))->assertForbidden();
        $this->delete(route('timetable.proxy.destroy', $p))->assertForbidden();
        $this->post(route('timetable.proxy.restore', $p->id))->assertForbidden();
        $this->delete(route('timetable.proxy.force', $p->id))->assertForbidden();
        $this->post(route('timetable.proxy.bulk'), ['action' => 'delete', 'ids' => [$p->id]])->assertForbidden();
        $this->assertNotSoftDeleted($p);
    }

    public function test_a_user_without_timetable_permissions_gets_403_everywhere(): void
    {
        $p = $this->proxy($this->e1, $this->t4);
        $outsider = User::create(['name' => 'Parent', 'username' => 'parent-x', 'password' => bcrypt('x'), 'is_active' => true]);
        $outsider->assignRole('parent');
        $this->actingAs($outsider);

        foreach ([
            route('timetable.proxy.board'), route('timetable.proxy.index'), route('timetable.proxy.show', $p),
            route('timetable.proxy.edit', $p), route('timetable.proxy.report'), route('timetable.proxy.report.print'),
            route('timetable.proxy.export', ['format' => 'csv']),
        ] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('timetable.proxy.taken', $p))->assertForbidden();
        $this->saveBoard([$this->e2->id => $this->row($this->t4)])->assertForbidden();
    }

    // ---- every page renders --------------------------------------------------------------------------------------

    public function test_every_proxy_page_renders_for_the_admin(): void
    {
        $p = $this->proxy($this->e1, $this->t4);
        $this->proxy($this->e2, $this->t4, null, ['status' => 'taken', 'taken_at' => now()]);
        $d = $this->monday->toDateString();

        foreach ([
            route('timetable.proxy.board'), route('timetable.proxy.board', ['date' => $d]),
            route('timetable.proxy.board', ['date' => $d, 'extra' => [$this->t7->id]]),
            route('timetable.proxy.board', ['date' => $d, 'add_teacher' => $this->t7->id]),
            route('timetable.proxy.board', ['date' => $this->monday->copy()->next(Carbon::FRIDAY)->toDateString()]),   // not a school day
            route('timetable.proxy.board', ['date' => now()->addYears(3)->toDateString()]),                            // outside the year
            route('timetable.proxy.board', ['date' => 'junk', 'extra' => 'junk']),
            route('timetable.proxy.index'), route('timetable.proxy.index', ['trashed' => 1]),
            route('timetable.proxy.show', $p), route('timetable.proxy.edit', $p),
            route('timetable.proxy.report'), route('timetable.proxy.report', ['from' => 'x', 'to' => 'y']),
            route('timetable.proxy.report.print'),
            route('timetable.teacher'), route('timetable.routine'),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        // The board marks a taken row as a record and offers a cancel box on an assigned one.
        $this->get(route('timetable.proxy.board', ['date' => $d]))->assertSee('Taken')->assertSee('Cancel this proxy');
        // The detail page keeps the history.
        $this->get(route('timetable.proxy.show', $p))->assertSee('History')->assertSee('Created proxy class');
    }

    public function test_a_teacher_who_is_not_marked_away_can_be_added_by_hand(): void
    {
        // T7 is not on leave and not absent: not listed until the admin adds them.
        $before = app(ProxyService::class)->board($this->monday);
        $this->assertNotContains($this->t7->id, collect($before['groups'])->map(fn ($g) => $g['staff']->id)->all());
        $this->assertArrayHasKey($this->t7->id, $before['extraOptions']);

        $after = app(ProxyService::class)->board($this->monday, [$this->t7->id]);
        $this->assertContains($this->t7->id, collect($after['groups'])->map(fn ($g) => $g['staff']->id)->all());
        $this->assertArrayNotHasKey($this->t7->id, $after['extraOptions']);

        // ... and the default reason is "other" for a hand-added teacher.
        $this->saveBoard([$this->e6->id => ['substitute_id' => $this->t4->id]], extra: [$this->t7->id])->assertSessionHasNoErrors();
        $this->assertSame('other', ProxyClass::first()->reason);
    }
}
