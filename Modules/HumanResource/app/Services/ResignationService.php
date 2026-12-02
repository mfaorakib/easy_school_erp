<?php

namespace Modules\HumanResource\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\HumanResource\Models\ResignationApplication;
use Modules\HumanResource\Models\Staff;

/**
 * Mirrors Leave's apply→review shape. The behaviour Leave doesn't have:
 * approving a resignation ends the person's employment — it stamps the staff
 * record (leaving_date + is_active=false, the same fields the Documents module's
 * Experience Certificate reads) AND switches their login off and signs them out
 * everywhere, so a resigned member can no longer get into the system.
 */
class ResignationService
{
    public function apply(int $staffId, string $intendedLastDay, ?string $reason = null): ResignationApplication
    {
        $open = ResignationApplication::where('staff_id', $staffId)
            ->whereIn('status', [ResignationApplication::STATUS_PENDING, ResignationApplication::STATUS_APPROVED])
            ->first();

        if ($open) {
            throw ValidationException::withMessages([
                'intended_last_day' => $open->status === ResignationApplication::STATUS_APPROVED
                    ? __('a2.resignation_has_approved')
                    : __('a2.resignation_has_pending'),
            ]);
        }

        return ResignationApplication::create([
            'staff_id' => $staffId,
            'reason' => $reason,
            'intended_last_day' => $intendedLastDay,
            'status' => ResignationApplication::STATUS_PENDING,
        ]);
    }

    public function review(ResignationApplication $application, string $status, ?string $note = null): ResignationApplication
    {
        return DB::transaction(function () use ($application, $status, $note) {
            // Re-read under a lock: two admins pressing Approve together must not both succeed.
            $application = ResignationApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();

            if ($application->status !== ResignationApplication::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'status' => __('a2.resignation_already_reviewed', ['status' => __('a2.status_'.$application->status)]),
                ]);
            }

            if ($status === ResignationApplication::STATUS_APPROVED) {
                $alreadyLeft = ResignationApplication::where('staff_id', $application->staff_id)
                    ->where('status', ResignationApplication::STATUS_APPROVED)
                    ->whereKeyNot($application->id)
                    ->exists();

                if ($alreadyLeft) {
                    throw ValidationException::withMessages(['status' => __('a2.resignation_has_approved')]);
                }
            }

            $application->update([
                'status' => $status,
                'review_note' => $note,
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
            ]);

            if ($status === ResignationApplication::STATUS_APPROVED) {
                $staff = Staff::withTrashed()->find($application->staff_id);

                if ($staff) {
                    $staff->update([
                        'leaving_date' => $application->intended_last_day,
                        'is_active' => false,
                    ]);

                    $this->endAccess($staff->user()->withTrashed()->first());
                }
            }

            return $application;
        });
    }

    /**
     * Switch a user's login off and end every session they have open.
     *
     * is_active=false already stops a fresh login (AuthService only accepts active
     * users); the rest signs out whoever is signed in right now: database sessions
     * are removed, the "remember me" token is rotated, and the
     * EnsureAccountIsActive middleware refuses any session that survives (file/redis
     * session drivers can't be listed by user).
     */
    public function endAccess(?User $user): void
    {
        if (! $user) {
            return;
        }

        $user->forceFill(['is_active' => false, 'remember_token' => Str::random(60)])->save();

        $table = config('session.table', 'sessions');
        if (config('session.driver') === 'database' && \Illuminate\Support\Facades\Schema::hasTable($table)) {
            DB::table($table)->where('user_id', $user->id)->delete();
        }
    }
}
