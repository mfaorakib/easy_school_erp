<?php

namespace Modules\AcademicCore\Services\StudentProfile;

use Illuminate\Support\Collection;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Foundation\Models\AcademicYear;

/**
 * Everything the profile's tabs share: the student, the tab being shown, the academic
 * year being looked at (one session, or all of them) and the enrolments across years.
 * Built once per request by StudentProfileService::context().
 */
final class ProfileContext
{
    /** @var array<int,string> */
    public array $classNames = [];

    /** @var array<int,string> */
    public array $sectionNames = [];

    /** @var array<int,string> keys of the tabs this viewer may open */
    public array $visibleTabs = [];

    /** "All years" was asked for on a tab that has no such view; the active/default year is shown instead. */
    public bool $allUnsupported = false;

    /** @var array<string,mixed> per-request cache for numbers several parts of one page need */
    private array $memo = [];

    /**
     * @param  Collection<int,AcademicYear>  $years  every session, newest first, keyed by id
     * @param  Collection<int,StudentRecord>  $records  every enrolment of the student, any session
     */
    public function __construct(
        public readonly Student $student,
        public readonly string $tab,
        public readonly Collection $years,
        public readonly ?AcademicYear $activeYear,
        public readonly ?int $yearId,
        public readonly Collection $records,
        public readonly ?StudentRecord $currentRecord,
        public readonly ?StudentRecord $yearRecord,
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

    public function className(?int $id): string
    {
        return $id ? ($this->classNames[$id] ?? '—') : '—';
    }

    public function sectionName(?int $id): string
    {
        return $id ? ($this->sectionNames[$id] ?? '—') : '—';
    }

    /** "Class 5 · A" for an enrolment. */
    public function placement(?StudentRecord $record): string
    {
        return $record ? $this->className($record->class_id).' · '.$this->sectionName($record->section_id) : '—';
    }

    public function yearTitle(?int $yearId): string
    {
        return $yearId ? ($this->years->get($yearId)?->title ?? '—') : '—';
    }

    /** The enrolment held in a given session (the live one when there are two). */
    public function recordFor(?int $yearId): ?StudentRecord
    {
        return $yearId
            ? $this->records->where('academic_year_id', $yearId)->sortBy([['is_promote', 'asc'], ['id', 'desc']])->first()
            : null;
    }

    /**
     * The (class, section, session) combinations to read class-level data for (homework,
     * routine ...): one session, or every session the student was enrolled in.
     *
     * @return Collection<int,array{class_id:int,section_id:int,academic_year_id:int}>
     */
    public function placements(): Collection
    {
        $records = $this->isAllYears() ? $this->records : $this->records->where('academic_year_id', $this->yearId);

        return $records
            ->map(fn ($r) => ['class_id' => (int) $r->class_id, 'section_id' => (int) $r->section_id, 'academic_year_id' => (int) $r->academic_year_id])
            ->unique(fn ($p) => implode('-', $p))
            ->values();
    }

    /** Every fee assignment of the student (all sessions) with its FeeService balance — loaded once per request. */
    public function ledger(): Collection
    {
        return $this->remember('ledger', fn () => FeesTab::ledger($this->student->id));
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
