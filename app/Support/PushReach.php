<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which of these logins can actually be pushed to.
 *
 * A web push goes to a DEVICE a person opted in on, not to a person: someone with a login who never turned
 * notifications on (or never installed the app) is reachable only through the in-app bell. Anything that
 * messages people by push - "Send message", fee reminders - uses this to report its reach honestly rather
 * than claiming it "sent to everyone".
 */
class PushReach
{
    /**
     * @param  array<int, int>  $userIds
     * @return Collection<int, int> the ids among $userIds with at least one subscribed device
     */
    public static function users(array $userIds): Collection
    {
        if ($userIds === []) {
            return collect();
        }

        return DB::table('push_subscriptions')
            ->where('subscribable_type', (new User)->getMorphClass())
            ->whereIn('subscribable_id', $userIds)
            ->distinct()->pluck('subscribable_id')->values();
    }
}
