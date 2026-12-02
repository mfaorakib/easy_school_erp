<?php

namespace Modules\Access\Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Modules\Access\Rules\StrongPassword;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * The shell / sign-in bugs from the browser QA round: PW-1, PW-2, FP-1, PH-1, L-1, L-2, E-2, G-1, G-3, PWA.
 */
class ShellAndPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
    }

    private function member(string $role = 'teacher', string $password = 'Current#Pass1'): User
    {
        $u = User::create(['name' => 'Some Member', 'username' => 'somemember', 'email' => 'somemember@x.test', 'password' => $password, 'is_active' => true]);
        $u->assignRole($role);
        $this->actingAs($u);

        return $u;
    }

    // ---- PW-1 ------------------------------------------------------------------------------

    public function test_pw1_the_password_policy_refuses_weak_common_and_unchanged_passwords(): void
    {
        $this->member();
        $change = fn (string $new) => $this->put(route('profile.password'), ['current_password' => 'Current#Pass1', 'password' => $new, 'password_confirmation' => $new]);

        foreach (['12345678', 'password', 'qwertyui', 'Password1', 'aaaaaaaa', 'abcdefgh', '1234567', 'Current#Pass1'] as $bad) {
            $change($bad)->assertSessionHasErrors('password');
        }
        $this->assertTrue(Hash::check('Current#Pass1', auth()->user()->fresh()->password));

        $change('Blue-Harbour-47')->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('Blue-Harbour-47', auth()->user()->fresh()->password));
    }

    public function test_pw1_the_rule_gives_a_specific_reason(): void
    {
        $rule = new StrongPassword;
        $why = function (string $value) use ($rule) {
            $msg = null;
            $rule->validate('password', $value, function ($m) use (&$msg) { $msg = $m; });

            return $msg;
        };

        $this->assertSame(__('a11.password_short'), $why('abc12'));
        $this->assertSame(__('a11.password_mix'), $why('12345678'));
        $this->assertSame(__('a11.password_common'), $why('password123'));
        $this->assertNull($why('Blue-Harbour-47'));
    }

    // ---- PW-2 ------------------------------------------------------------------------------

    public function test_pw2_changing_the_password_signs_out_the_other_sessions_but_not_this_one(): void
    {
        $user = $this->member();
        $oldHash = $user->password;

        $this->put(route('profile.password'), ['current_password' => 'Current#Pass1', 'password' => 'Blue-Harbour-47', 'password_confirmation' => 'Blue-Harbour-47'])
            ->assertSessionHasNoErrors();

        // This device stays signed in ...
        $this->get(route('profile.edit'))->assertOk();

        // ... another device's session (stamped with the OLD password hash) is signed out.
        $this->flushSession();
        $this->withSession(['password_hash_web' => $oldHash, 'password_hash_user_web' => $user->id])->get(route('profile.edit'))->assertRedirect(route('login'));
    }

    public function test_pw2_a_password_reset_by_an_admin_ends_the_users_sessions_too(): void
    {
        $victim = User::create(['name' => 'Victim', 'username' => 'victim', 'password' => 'Current#Pass1', 'is_active' => true]);
        $victim->assignRole('teacher');
        $oldHash = $victim->password;

        $this->actingAsRole('admin');
        $this->put(route('access.users.password', $victim), ['password' => 'Blue-Harbour-47', 'password_confirmation' => 'Blue-Harbour-47'])->assertSessionHas('status');

        $this->flushSession();
        $this->actingAs($victim->fresh())->withSession(['password_hash_web' => $oldHash, 'password_hash_user_web' => $victim->id])->get(route('profile.edit'))->assertRedirect(route('login'));
    }

    // ---- FP-1 ------------------------------------------------------------------------------

    public function test_fp1_the_reset_mail_is_sent_after_the_response_and_both_branches_answer_alike(): void
    {
        User::create(['name' => 'Real', 'username' => 'real', 'email' => 'real@x.test', 'password' => 'Current#Pass1', 'is_active' => true]);

        Bus::fake();
        $exists = $this->post(route('password.email'), ['identifier' => 'real@x.test']);
        Bus::assertDispatchedAfterResponse(CallQueuedClosure::class);   // nothing is sent while the visitor waits

        $missing = $this->post(route('password.email'), ['identifier' => 'nobody@x.test']);

        $exists->assertRedirect()->assertSessionHas('status', __('ui.reset_link_sent'));
        $missing->assertRedirect()->assertSessionHas('status', __('ui.reset_link_sent'));
    }

    public function test_fp1_the_mail_is_still_sent_in_the_end(): void
    {
        $u = User::create(['name' => 'Real', 'username' => 'real', 'email' => 'real@x.test', 'password' => 'Current#Pass1', 'is_active' => true]);

        Notification::fake();
        $this->post(route('password.email'), ['identifier' => 'real'])->assertSessionHas('status');

        Notification::assertSentTo($u, ResetPassword::class);
    }

    public function test_pw1_the_reset_by_email_form_applies_the_policy(): void
    {
        $u = User::create(['name' => 'Real', 'username' => 'real', 'email' => 'real@x.test', 'password' => 'Current#Pass1', 'is_active' => true]);
        $token = app('auth.password.broker')->createToken($u);

        $this->post(route('password.update'), ['token' => $token, 'email' => 'real@x.test', 'password' => '12345678', 'password_confirmation' => '12345678'])
            ->assertSessionHasErrors('password');
        $this->post(route('password.update'), ['token' => $token, 'email' => 'real@x.test', 'password' => 'Blue-Harbour-47', 'password_confirmation' => 'Blue-Harbour-47'])
            ->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('Blue-Harbour-47', $u->fresh()->password));
    }

    // ---- PH-1 ------------------------------------------------------------------------------

    public function test_ph1_the_profile_phone_is_validated_and_a_real_clash_is_reported_as_one(): void
    {
        $this->member();
        User::create(['name' => 'Other', 'username' => 'other', 'phone' => '01711111111', 'password' => 'Current#Pass1', 'is_active' => true]);

        $this->put(route('profile.update'), ['name' => 'Some Member', 'phone' => 'abc'])
            ->assertSessionHasErrors('phone');
        $this->assertStringNotContainsString('already been taken', session('errors')->first('phone'));
        $this->assertStringContainsString('valid phone number', session('errors')->first('phone'));

        $this->put(route('profile.update'), ['name' => 'Some Member', 'phone' => '01711111111'])->assertSessionHasErrors(['phone' => __('a11.taken')]);

        $this->put(route('profile.update'), ['name' => 'Some Member', 'phone' => '+8801722222222'])->assertSessionHasNoErrors();
        $this->assertSame('+8801722222222', auth()->user()->fresh()->phone);

        // Clearing it is fine.
        $this->put(route('profile.update'), ['name' => 'Some Member', 'phone' => ''])->assertSessionHasNoErrors();
    }

    // ---- Where each person lands after signing in -------------------------------------------

    public function test_staff_land_on_the_staff_portal_admins_on_the_dashboard_and_families_on_their_portal(): void
    {
        $make = function (string $role, string $name, bool $staff) {
            $u = User::create(['name' => $name, 'username' => $name, 'password' => 'Current#Pass1', 'is_active' => true]);
            $u->assignRole($role);
            if ($staff) {
                \Modules\HumanResource\Models\Staff::create(['user_id' => $u->id, 'first_name' => $name, 'is_active' => true]);
            }

            return $u;
        };

        $cases = [
            // role => [has a staff record?, expected landing page]
            'teacher' => [true, '/staff-portal'],
            'accountant' => [true, '/staff-portal'],
            'librarian' => [true, '/staff-portal'],
            'receptionist' => [true, '/staff-portal'],
            'driver' => [true, '/staff-portal'],
            'admin' => [true, '/dashboard'],            // admins keep the school dashboard
            'super-admin' => [true, '/dashboard'],
            'teacher ' => [false, '/dashboard'],        // no staff record -> nothing to open in the portal
            'parent' => [false, '/portal'],
            'student' => [false, '/portal'],
        ];

        foreach ($cases as $role => [$hasStaff, $expected]) {
            $user = $make(trim($role), 'u'.md5($role), $hasStaff);

            $this->assertSame($expected, $user->homePath(), "homePath for {$role}");

            // The installed app's start URL (/app) sends them to the same place.
            $this->actingAs($user)->get('/app')->assertRedirect($expected);
        }

        // And the real sign-in does (kept to a few: the login route is throttled to 5 a minute).
        foreach (['teacher' => '/staff-portal', 'admin' => '/dashboard', 'parent' => '/portal'] as $role => $expected) {
            $user = User::where('username', 'u'.md5($role))->firstOrFail();
            $this->post('/logout');
            $this->post(route('login'), ['identifier' => $user->username, 'password' => 'Current#Pass1'])->assertRedirect($expected);
        }
    }

    // ---- L-1 / L-2 -------------------------------------------------------------------------

    public function test_l1_the_login_pages_never_leak_their_css_through_turbo_and_log_out_is_a_full_page_load(): void
    {
        foreach ([route('login'), route('password.request')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('name="turbo-visit-control" content="reload"', false)
                ->assertSee('data-turbo="false"', false);
        }

        $this->member('super-admin');
        $this->get(route('dashboard'))->assertOk()
            ->assertSee('data-turbo="false" data-logout', false)   // logging out loads the login page fresh (L-1)
            ->assertSee('logout-overlay', false);                  // and says "Signing out…" at once (L-2)
    }

    // ---- E-2 -------------------------------------------------------------------------------

    public function test_e2_the_403_page_has_the_app_shell_a_back_link_and_a_dashboard_link(): void
    {
        $this->member('teacher');

        $this->get(route('access.users.index'))->assertForbidden()
            ->assertSee(__('a11.err_403_title'))
            ->assertSee(__('a11.err_back'))
            ->assertSee(__('ui.dashboard'))
            ->assertSee(route('app.home'), false)
            ->assertSee('id="esSidebar"', false);                  // the shell, not a bare page
    }

    public function test_e2_404_and_guest_error_pages_render_and_500_never_needs_the_shell(): void
    {
        $this->get('/no/such/page-anywhere')->assertNotFound()->assertSee(__('a11.err_404_title'))->assertSee('class="err"', false);

        $this->member('teacher');
        $this->get('/no/such/page-anywhere')->assertNotFound()->assertSee(__('a11.err_404_title'))->assertSee('id="esSidebar"', false);

        foreach ([419 => 'err_419_title', 500 => 'err_500_title'] as $code => $key) {
            $html = view('errors.'.$code)->render();
            $this->assertStringContainsString(__('a11.'.$key), $html);
            $this->assertStringContainsString(__('a11.err_back'), $html);
            $this->assertStringNotContainsString('esSidebar', $html);   // stand-alone: no database / session needed
        }

        Route::get('/_t419', fn () => abort(419));
        $this->get('/_t419')->assertStatus(419)->assertSee(__('a11.err_419_title'));
    }

    // ---- G-1 / G-3 -------------------------------------------------------------------------

    public function test_g1_g3_the_default_permissions_cover_what_qa_found_missing(): void
    {
        $this->assertTrue(Role::findByName('teacher')->hasPermissionTo('timetable.view'));
        $this->assertTrue(Role::findByName('teacher')->hasPermissionTo('examination.view'));
        $this->assertTrue(Role::findByName('receptionist')->hasPermissionTo('students.view'));
        $this->assertFalse(Role::findByName('teacher')->hasPermissionTo('examination.delete'));   // only what was missing

        $this->actingAsRole('teacher');
        $this->get(route('timetable.teacher'))->assertOk();
        $this->get(route('exam.schedules.index'))->assertOk();
    }

    public function test_g1_g3_an_existing_database_gets_them_through_the_data_migration_without_losing_tuning(): void
    {
        $teacher = Role::findByName('teacher');
        $receptionist = Role::findByName('receptionist');
        // Simulate a database seeded before this release, with a school's own tuning on top.
        $teacher->revokePermissionTo(['timetable.view', 'examination.view']);
        $receptionist->revokePermissionTo('students.view');
        $receptionist->revokePermissionTo('front_office.create');   // the school's own choice
        Role::findByName('admin')->revokePermissionTo(['users.create', 'users.edit', 'users.delete', 'users.reset_password']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $migration = require base_path('Modules/Access/database/migrations/2026_12_01_110000_grant_new_user_and_role_default_permissions.php');
        $migration->up();
        $migration->up();   // idempotent

        $this->assertTrue($teacher->fresh()->hasPermissionTo('timetable.view'));
        $this->assertTrue($teacher->fresh()->hasPermissionTo('examination.view'));
        $this->assertTrue($receptionist->fresh()->hasPermissionTo('students.view'));
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('users.edit'));
        $this->assertFalse($receptionist->fresh()->hasPermissionTo('front_office.create'), 'the migration only adds, it never undoes tuning');
    }

    public function test_deploys_still_do_not_wipe_a_roles_permissions(): void
    {
        $teacher = Role::findByName('teacher');
        $teacher->syncPermissions(['students.view']);   // a school stripped this role down
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seed(\Modules\Access\Database\Seeders\AccessDatabaseSeeder::class);   // what every container boot runs

        $this->assertSame(['students.view'], $teacher->fresh()->permissions->pluck('name')->all());
        // ... but the super admin always keeps every permission, new ones included.
        $this->assertSame(count(\Modules\Access\Support\PermissionRegistry::keys()), Role::findByName('super-admin')->permissions()->count());
    }

    // ---- PWA -------------------------------------------------------------------------------

    public function test_the_manifest_is_complete_and_consistent_with_the_shell(): void
    {
        $m = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

        $this->assertSame('/app', $m['id']);
        $this->assertSame('/app', $m['start_url']);
        $this->assertSame('en', $m['lang']);
        $this->assertSame('#0d7d5e', $m['theme_color']);
        $this->assertNotEmpty($m['shortcuts']);
        $this->assertContains('maskable', array_column($m['icons'], 'purpose'));
        foreach ($m['shortcuts'] as $s) {
            $this->assertStringStartsWith('/', $s['url']);
        }

        $this->member('super-admin');
        $this->get(route('dashboard'))->assertSee('name="theme-color" content="#0d7d5e"', false);
    }
}
