<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Modules\Access\Enums\Role;

/**
 * The bottom tab bar on phones: Home, the three things this person does most, and "More".
 *
 * The admin sidebar is a ~170-link tree, which is a desktop idea; on a phone it was a drawer, and a drawer
 * hides everything one tap further than it should be. So on a phone the daily jobs are always one tap away
 * and everything else is on the "More" page.
 *
 * The three slots follow the role, taken from the real sidebar links (by slug) so each still obeys the licence,
 * the permissions and the Sidebar Manager: a tab for a page the user may not open is simply not shown, and the
 * slot is given to the next job on the list. Nothing here invents a route.
 */
class MobileTabs
{
    /** Per role, the jobs in priority order. Only the first three the user is allowed to open are used. */
    private const JOBS = [
        'accountant' => ['fee_collect', 'fees_due_report', 'fee_receipts', 'income', 'expense'],
        'teacher' => ['student_attendance', 'marks_entry', 'class_routine', 'homeworks', 'teacher_timetable'],
        'receptionist' => ['visitors', 'enquiries', 'admission', 'call_log', 'complaints'],
        'librarian' => ['issue_return', 'books', 'library_members', 'book_issue_history'],
        // Admins, super admins and anyone else with a broad menu.
        'default' => ['admission', 'fee_collect', 'student_attendance', 'all_students', 'notices'],
    ];

    private const ICONS = [
        'fee_collect' => 'fa-sack-dollar', 'fees_due_report' => 'fa-file-invoice-dollar', 'fee_receipts' => 'fa-receipt',
        'income' => 'fa-arrow-trend-up', 'expense' => 'fa-arrow-trend-down',
        'student_attendance' => 'fa-clipboard-user', 'marks_entry' => 'fa-pen-to-square', 'class_routine' => 'fa-calendar-days',
        'homeworks' => 'fa-book', 'teacher_timetable' => 'fa-calendar-week',
        'visitors' => 'fa-id-badge', 'enquiries' => 'fa-circle-question', 'call_log' => 'fa-phone', 'complaints' => 'fa-comment-dots',
        'admission' => 'fa-user-plus', 'all_students' => 'fa-user-graduate', 'notices' => 'fa-bullhorn',
        'issue_return' => 'fa-book-open-reader', 'books' => 'fa-book', 'library_members' => 'fa-users', 'book_issue_history' => 'fa-clock-rotate-left',
    ];

    private const SLOTS = 3;

    public function __construct(private readonly SidebarNav $nav) {}

    /**
     * The tabs in order for the signed-in user: Home, up to three role jobs, More.
     *
     * Always the CURRENT user, like SidebarNav it reads from: a user passed in could disagree with the user the
     * menu was filtered for, and then a tab could point at a page that user may not open.
     *
     * @return array<int, array{key:string, label:string, url:string, icon:string, match:array<int,string>}>
     */
    public function tabs(): array
    {
        $bySlug = collect($this->nav->searchIndex())->keyBy('slug');

        $picked = [];
        foreach ($this->jobsFor() as $slug) {
            if (count($picked) === self::SLOTS) {
                break;
            }
            if ($bySlug->has($slug)) {
                $link = $bySlug[$slug];
                $picked[] = [
                    'key' => $slug, 'label' => $this->shortLabel($slug, $link['label']), 'url' => $link['url'],
                    'icon' => self::ICONS[$slug] ?? 'fa-circle', 'match' => [$this->pathOf($link['url'])],
                ];
            }
        }

        return array_merge(
            [['key' => 'home', 'label' => __('mt.home'), 'url' => route('dashboard'), 'icon' => 'fa-house', 'match' => ['/dashboard']]],
            $picked,
            [['key' => 'more', 'label' => __('mt.more'), 'url' => route('more.index'), 'icon' => 'fa-grip', 'match' => ['/more']]],
        );
    }

    /** @return array<int, string> the role's jobs, then the general list as a fallback for any slot it cannot fill. */
    private function jobsFor(): array
    {
        $user = Auth::user();
        $own = [];
        foreach (['accountant' => Role::Accountant, 'teacher' => Role::Teacher, 'receptionist' => Role::Receptionist, 'librarian' => Role::Librarian] as $key => $role) {
            if ($user && method_exists($user, 'hasRole') && $user->hasRole($role->value)) {
                $own = array_merge($own, self::JOBS[$key]);
            }
        }

        return array_values(array_unique(array_merge($own, self::JOBS['default'])));
    }

    /** A tab has room for about ten characters: "Student Attendance" becomes "Attendance". Falls back to the menu's own label. */
    private function shortLabel(string $slug, string $fallback): string
    {
        return \Illuminate\Support\Facades\Lang::has('mt.tab_'.$slug) ? __('mt.tab_'.$slug) : $fallback;
    }

    /** "/fees/collect" from a full URL: tabs are matched to the page by path prefix. */
    private function pathOf(string $url): string
    {
        return rtrim((string) parse_url($url, PHP_URL_PATH), '/') ?: '/';
    }
}
