<?php

namespace Modules\Foundation\Services;

use App\Core\Support\Context;
use Illuminate\Support\Facades\DB;
use Modules\Foundation\Models\AcademicYear;

/**
 * Academic-year lifecycle (the reference system SmAcademicYearController logic, cleaned up):
 * create → activate → clone structure into the new year.
 */
class AcademicYearService
{
    /** Active year id, resolved once per request. */
    public function activeId(): ?int
    {
        return Context::academicYearId();
    }

    public function active(): ?AcademicYear
    {
        return AcademicYear::current();
    }

    /**
     * Create a year and (optionally) activate it. When $cloneFromId is given,
     * structural data is copied into the new year by registered cloners.
     */
    public function create(array $data, bool $activate = true, ?int $cloneFromId = null): AcademicYear
    {
        return DB::transaction(function () use ($data, $activate, $cloneFromId) {
            $year = AcademicYear::create([
                'title' => $data['title'],
                'year' => $data['year'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'template_id' => $cloneFromId,
                'is_active' => false,
            ]);

            if ($cloneFromId) {
                $this->cloneStructure($cloneFromId, $year->id);
            }

            if ($activate) {
                $this->activate($year->id);
            }

            return $year->refresh();
        });
    }

    /** Flip the single active year (the reference system sessionChange). */
    public function activate(int $yearId): void
    {
        DB::transaction(function () use ($yearId) {
            AcademicYear::query()->update(['is_active' => false]);
            AcademicYear::whereKey($yearId)->update(['is_active' => true]);
        });

        Context::setAcademicYearId($yearId);
    }

    /**
     * Copy year-scoped structural rows from one year to another.
     * Cloners are registered per module (classes, sections, subjects, grades…)
     * by that module's service provider, keyed so a module that boots twice (as
     * in a test run) registers its cloner once. Each cloner must be safe to run
     * again on a year that already has some of the rows.
     *
     * @var array<string,callable(int,int):void>
     */
    protected static array $cloners = [];

    public static function registerCloner(callable $cloner, ?string $key = null): void
    {
        if ($key === null) {
            static::$cloners[] = $cloner;

            return;
        }

        static::$cloners[$key] = $cloner;
    }

    /**
     * Copy the school's structure (classes, sections, subjects, grade scale, exam
     * types, rooms...) from one session into another that has none of it yet, so a
     * new session starts as a working school instead of an empty one.
     */
    public function copyStructure(int $fromYearId, int $toYearId): void
    {
        if ($fromYearId === $toYearId) {
            throw new \InvalidArgumentException('Pick a different session to copy from.');
        }

        DB::transaction(fn () => $this->cloneStructure($fromYearId, $toYearId));
    }

    /** Whether the session has any classes yet - the marker for "this session has been set up". */
    public function hasStructure(int $yearId): bool
    {
        return DB::table('classes')->where('academic_year_id', $yearId)->whereNull('deleted_at')->exists();
    }

    protected function cloneStructure(int $fromYearId, int $toYearId): void
    {
        foreach (static::$cloners as $cloner) {
            $cloner($fromYearId, $toYearId);
        }
    }
}
