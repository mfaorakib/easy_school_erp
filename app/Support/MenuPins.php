<?php

namespace App\Support;

use App\Models\MenuPin;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pinned menu pages ("favourites"): the few pages a person opens all day, one tap from anywhere.
 *
 * What can be pinned is exactly what the signed-in user can open from the menu - the pin is validated against
 * SidebarNav::searchIndex(), which already applies licences, permissions and the Sidebar Manager. A pin is stored
 * by the page's stable key, never its label or URL, so a rename or a language change cannot lose it; and if a page
 * later stops being available to someone (permission removed, feature unlicensed) their pin simply stops showing
 * and comes back if access does - it is never deleted behind their back.
 *
 * Capped at MAX: a pinned list that grows into a second menu defeats its purpose.
 */
class MenuPins
{
    public const MAX = 8;

    public function __construct(private readonly SidebarNav $nav) {}

    /** Every page this user can open, keyed by pin key. */
    private function pages(): Collection
    {
        return collect($this->nav->searchIndex())->keyBy('key');
    }

    /**
     * The signed-in user's pins, in the order they pinned them, as menu entries (label, url, icon, ...).
     * Pins for pages they can no longer open are left out.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function pinned(): Collection
    {
        $user = Auth::user();
        if (! $user) {
            return collect();
        }

        $pages = $this->pages();

        return MenuPin::query()->where('user_id', $user->getAuthIdentifier())
            ->orderBy('position')->orderBy('id')
            ->pluck('pin_key')
            ->map(fn ($key) => $pages->get($key))
            ->filter()
            ->values();
    }

    /** The menu entry for the page being viewed right now, or null when it is not a menu page (a student's profile, say). */
    public function current(): ?array
    {
        return collect($this->nav->searchIndex())->first(fn ($p) => $p['active']);
    }

    /**
     * Pin the page if it is not pinned, unpin it if it is.
     *
     * @return array{pinned: bool, pins: Collection<int, array<string, mixed>>}
     *
     * @throws ValidationException for a page that does not exist for this user, or when the list is full
     */
    public function toggle(string $key): array
    {
        $user = Auth::user();
        $page = $this->pages()->get($key);

        if (! $user || ! $page) {
            // Not a menu page, or one this user may not open: refused the same way, so a key cannot be probed.
            throw ValidationException::withMessages(['key' => __('pn.unknown')]);
        }

        $pinned = DB::transaction(function () use ($user, $key) {
            $existing = MenuPin::where('user_id', $user->getAuthIdentifier())->where('pin_key', $key)->first();

            if ($existing) {
                $existing->delete();

                return false;
            }

            if ($this->pinned()->count() >= self::MAX) {
                throw ValidationException::withMessages(['key' => __('pn.limit', ['n' => self::MAX])]);
            }

            MenuPin::create([
                'user_id' => $user->getAuthIdentifier(), 'pin_key' => $key,
                'position' => (int) MenuPin::where('user_id', $user->getAuthIdentifier())->max('position') + 1,
            ]);

            return true;
        });

        return ['pinned' => $pinned, 'pins' => $this->pinned()];
    }
}
