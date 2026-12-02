<?php

namespace Modules\HumanResource\Services\Profile;

use Illuminate\Support\Collection;
use Modules\Foundation\Models\AcademicYear;
use Modules\HumanResource\Models\Staff;

/**
 * Everything the profile's tabs share: the staff member, the tab being shown, the academic
 * year being looked at (one session, or all of them) and what the viewer may open.
 * Built once per request by StaffProfileService::context().
 */
final class ProfileContext
{
    /** @var list<string> keys of the tabs this viewer may open for this staff member */
    public array $visibleTabs = [];

    /** "All years" was asked for on a tab that has no such view; the active/default year is shown instead. */
    public bool $allUnsupported = false;

    /** @var array<string,mixed> per-request cache for numbers several parts of one page need */
    private array $memo = [];

    /** @param  Collection<int,AcademicYear>  $years  every session, newest first, keyed by id */
    public function __construct(
        public readonly Staff $staff,
        public readonly string $tab,
        public readonly Collection $years,
        public readonly ?AcademicYear $activeYear,
        public readonly ?int $yearId,
        public readonly bool $teaching,
    ) {}

    public function isAllYears(): bool
    {
        return $this->yearId === null;
    }

    public function year(): ?AcademicYear
    {
        return $this->yearId ? $this->years->get($this->yearId) : null;
    }

    /** The session being looked at is the one that is running now. */
    public function isActiveYear(): bool
    {
        return $this->activeYear !== null && $this->yearId === $this->activeYear->id;
    }

    /** First day of the session being looked at (null = every session). */
    public function from(): ?string
    {
        return $this->year()?->start_date?->toDateString();
    }

    /** Last day of the session being looked at (null = every session). */
    public function to(): ?string
    {
        return $this->year()?->end_date?->toDateString();
    }

    /** The session whose per-year data (classes taught, routine) a tab shows: the picked one, else the running one. */
    public function effectiveYearId(): ?int
    {
        return $this->yearId ?? $this->activeYear?->id ?? $this->years->keys()->first();
    }

    public function can(string $tab): bool
    {
        return in_array($tab, $this->visibleTabs, true);
    }

    /** Compute once per request: the KPI strip, the overview and the tab itself may all want the same figure. */
    public function remember(string $key, \Closure $compute): mixed
    {
        return array_key_exists($key, $this->memo) ? $this->memo[$key] : $this->memo[$key] = $compute();
    }

    /** Query-string pieces every tab link carries (the session being viewed). */
    public function carry(): array
    {
        return $this->yearId === null ? ['year' => 'all'] : ['year' => $this->yearId];
    }
}
