<?php

namespace App\Http\Controllers;

use App\Support\SidebarNav;

/**
 * The phone "More" page: the whole menu as big, tappable cards instead of a drawer.
 *
 * Built from the same SidebarNav the desktop sidebar uses, so it shows exactly what that user's sidebar would -
 * same licences, permissions, Sidebar-Manager order and hiding. A section is one tap, its pages one more, and
 * each is an ordinary page with the normal Back, which is what a drawer is not.
 */
class MoreController extends Controller
{
    public function index(SidebarNav $nav)
    {
        $sections = collect($nav->visibleSections())->map(fn ($s) => [
            'key' => $s['key'],
            'label' => $s['label'],
            'icon' => $s['icon'],
            'count' => $nav->renderableSubgroups($s)->sum(fn ($g) => count($g['links'])),
        ]);

        return view('more.index', compact('sections'));
    }

    public function section(SidebarNav $nav, string $section)
    {
        $found = collect($nav->visibleSections())->firstWhere('key', $section);
        abort_unless($found, 404);

        return view('more.section', [
            'section' => $found,
            'groups' => $nav->renderableSubgroups($found),
        ]);
    }
}
