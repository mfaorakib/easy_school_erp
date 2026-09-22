<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Give every existing staff member a staff_no.
 *
 * Nothing ever populated this column, so schools already running the system
 * have blank ID columns on every printed staff ID card and payroll bank
 * advice. StaffService::nextStaffNo() now issues one at creation; this fills
 * in the people who were created before that.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Continue past any numeric codes already in use (including trashed
        // rows) so a backfilled number can never collide with an issued one.
        $next = (int) DB::table('staff')
            ->whereRaw("staff_no REGEXP '^[0-9]+$'")
            ->max(DB::raw('CAST(staff_no AS UNSIGNED)')) + 1;

        // Only blanks are touched — a school's own legacy code in any other
        // format is left exactly as it is.
        $ids = DB::table('staff')
            ->where(fn ($q) => $q->whereNull('staff_no')->orWhere('staff_no', ''))
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            DB::table('staff')->where('id', $id)->update(['staff_no' => (string) $next]);
            $next++;
        }
    }

    public function down(): void
    {
        // Irreversible by design: the numbers may already be printed on cards,
        // and there is no record of which rows were blank beforehand.
    }
};
