<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\AcademicCore\Models\Guardian;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Foundation\Models\Designation;
use Modules\HumanResource\Models\Staff;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The top-bar search: people from /search (permission gated), menu pages from
 * /search/pages, and the box actually being on the page.
 */
class GlobalSearchTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
    }

    private function admit(string $first, string $last = 'Tester', array $extra = []): Student
    {
        return app(StudentAdmissionService::class)->admit(
            ['first_name' => $first, 'last_name' => $last] + $extra + $this->classAndSection()
        );
    }

    private function staffMember(string $name, string $no, ?string $mobile = null, ?string $designation = null): Staff
    {
        $user = User::create(['name' => $name, 'username' => 'u'.$no, 'password' => bcrypt('x'), 'is_active' => true]);

        return Staff::create([
            'user_id' => $user->id, 'staff_no' => $no, 'full_name' => $name, 'first_name' => $name,
            'mobile' => $mobile, 'is_active' => true,
            // A real designation matters: the search eager-loads it, and that query only runs when one exists.
            'designation_id' => $designation ? Designation::create(['title' => $designation, 'is_active' => true])->id : null,
        ]);
    }

    private function userWithNoPermissions(): User
    {
        Role::findOrCreate('nobody', 'web');
        $user = User::create(['name' => 'Nobody', 'username' => 'nobody', 'password' => bcrypt('x'), 'is_active' => true]);
        $user->assignRole('nobody');
        $this->actingAs($user);

        return $user;
    }

    public function test_a_guest_cannot_search(): void
    {
        $this->getJson(route('search', ['q' => 'ab']))->assertUnauthorized();
        $this->getJson(route('search.pages'))->assertUnauthorized();
    }

    public function test_fewer_than_two_characters_returns_nothing(): void
    {
        $this->actingAsRole('super-admin');
        $this->admit('Zubair');

        $this->getJson(route('search', ['q' => 'z']))->assertOk()->assertExactJson(['students' => [], 'staff' => []]);
        $this->getJson(route('search'))->assertOk()->assertExactJson(['students' => [], 'staff' => []]);
    }

    public function test_a_student_is_found_by_name_admission_number_and_roll(): void
    {
        $this->actingAsRole('super-admin');
        // admission_no is an integer column in this system.
        $s = $this->admit('Zubair', 'Hossain', ['admission_no' => 7788]);
        StudentRecord::where('student_id', $s->id)->update(['roll_no' => 42]);

        foreach (['zubair', 'Hossain', '7788', '42'] as $term) {
            $res = $this->getJson(route('search', ['q' => $term]))->assertOk();
            $this->assertContains($s->id, collect($res->json('students'))->pluck('id')->all(), "term [$term] should find the student");
        }

        $hit = collect($this->getJson(route('search', ['q' => 'Zubair']))->json('students'))->firstWhere('id', $s->id);
        $this->assertSame(route('academic.students.show', $s), $hit['url']);
        $this->assertStringContainsString('#7788', $hit['sub']);
        $this->assertStringContainsString('42', $hit['sub'], 'the roll is shown so two students of the same name can be told apart');
    }

    public function test_a_student_is_found_through_a_parents_phone_and_the_result_says_whose(): void
    {
        $this->actingAsRole('super-admin');
        $s = $this->admit('Nabila');
        $guardian = Guardian::create(['father_name' => 'Karim Uddin', 'father_mobile' => '01711000111', 'is_active' => true]);
        $s->update(['guardian_id' => $guardian->id]);

        $hit = collect($this->getJson(route('search', ['q' => '01711000111']))->json('students'))->firstWhere('id', $s->id);

        $this->assertNotNull($hit, 'a front-office clerk is often holding only the parent\'s number');
        $this->assertStringContainsString('Karim Uddin', $hit['hint']);
        $this->assertStringContainsString('01711000111', $hit['hint']);
    }

    public function test_the_fee_shortcut_is_offered_only_to_someone_who_can_collect_fees(): void
    {
        $s = $this->admit('Shorna');

        $this->actingAsRole('super-admin');
        $hit = collect($this->getJson(route('search', ['q' => 'Shorna']))->json('students'))->firstWhere('id', $s->id);
        $this->assertSame(route('fees.collect.index', ['student_id' => $s->id]), $hit['actions'][0]['url']);

        // Can view students, cannot touch fees: the profile link stays, the fee shortcut goes.
        $viewer = $this->userWithNoPermissions();
        $viewer->givePermissionTo('students.view');
        $hit = collect($this->getJson(route('search', ['q' => 'Shorna']))->json('students'))->firstWhere('id', $s->id);
        $this->assertNotNull($hit);
        $this->assertSame([], $hit['actions']);
    }

    public function test_someone_without_students_view_gets_no_students_and_someone_without_hr_view_no_staff(): void
    {
        $this->admit('Hidden', 'Pupil');
        $this->staffMember('Hidden Teacher', 'T-900');

        $this->userWithNoPermissions();
        $res = $this->getJson(route('search', ['q' => 'Hidden']))->assertOk();

        $this->assertSame([], $res->json('students'));
        $this->assertSame([], $res->json('staff'));
    }

    public function test_staff_are_found_by_name_number_and_mobile(): void
    {
        $this->actingAsRole('super-admin');
        $t = $this->staffMember('Rahima Begum', 'T-123', '01800555666', 'Head Teacher');

        foreach (['Rahima', 'T-123', '01800555666'] as $term) {
            $ids = collect($this->getJson(route('search', ['q' => $term]))->json('staff'))->pluck('id')->all();
            $this->assertContains($t->id, $ids, "term [$term] should find the staff member");
        }

        $hit = collect($this->getJson(route('search', ['q' => 'Rahima']))->json('staff'))->firstWhere('id', $t->id);
        $this->assertSame('#T-123 · Head Teacher', $hit['sub']);
        $this->assertSame(route('hr.staff.show', $t), $hit['url']);
    }

    public function test_like_wildcards_typed_by_the_user_are_literal(): void
    {
        $this->actingAsRole('super-admin');
        $this->admit('Plain', 'Name');

        // Unescaped, "%%" would match every student and "_a" every name with an "a" second.
        $this->assertSame([], $this->getJson(route('search', ['q' => '%%']))->json('students'));
        $this->assertSame([], $this->getJson(route('search', ['q' => '_l']))->json('students'));
    }

    public function test_results_are_capped_and_exact_admission_numbers_sort_first(): void
    {
        $this->actingAsRole('super-admin');
        // Twelve names that merely CONTAIN "55", and one student whose admission number IS 55
        // but whose name sorts last alphabetically: exactness must beat the alphabet.
        foreach (range(1, 12) as $i) {
            $this->admit('Num55x'.$i, 'Pupil');
        }
        $exact = $this->admit('Zeta', 'Last', ['admission_no' => 55]);

        $rows = $this->getJson(route('search', ['q' => '55']))->json('students');

        $this->assertCount(8, $rows);
        $this->assertSame($exact->id, $rows[0]['id'], 'an exact admission-number match leads');
    }

    public function test_the_pages_index_lists_what_the_sidebar_would_and_carries_multilanguage_keywords(): void
    {
        $this->actingAsRole('super-admin');

        $pages = collect($this->getJson(route('search.pages'))->assertOk()->json());

        $this->assertGreaterThan(100, $pages->count());
        $collect = $pages->first(fn ($p) => $p['url'] === route('fees.collect.index'));
        $this->assertNotNull($collect, 'Fee Collect is reachable from the search');
        $this->assertStringContainsString(' › ', $collect['path'], 'a result says where the page lives');
        $this->assertStringContainsString('আদায়', $collect['keywords'], 'Bengali synonyms are searchable whatever the interface language');
        $cache = (string) $this->getJson(route('search.pages'))->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache, 'the index is per user, so never a shared cache');
        $this->assertStringContainsString('max-age=300', $cache);
    }

    public function test_the_pages_index_never_offers_a_page_the_user_may_not_open(): void
    {
        $this->actingAsRole('super-admin');
        $everything = collect($this->getJson(route('search.pages'))->json())->pluck('url');

        $this->userWithNoPermissions();
        $limited = collect($this->getJson(route('search.pages'))->json())->pluck('url');

        $this->assertLessThan($everything->count(), $limited->count());
        $this->assertFalse($limited->contains(route('fees.collect.index')));
        $this->assertFalse($limited->contains(route('hr.staff.index')));
    }

    public function test_the_search_box_is_on_every_admin_page(): void
    {
        $this->actingAsRole('super-admin');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-gs-open', false)
            ->assertSee('id="gsOverlay"', false)
            ->assertSee(route('search'), false)
            ->assertSee(route('search.pages'), false);
    }
}
