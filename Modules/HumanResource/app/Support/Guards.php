<?php

namespace Modules\HumanResource\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Small helpers shared by the HR / Leave / Attendance controllers.
 */
final class Guards
{
    /**
     * An exception the shared trash contract understands: ManagesTrash::forceDestroy()
     * and bulk() already turn a QueryException into the friendly "still used by
     * other records" message, so a business guard on a permanent delete throws this
     * from beforeForceDelete() instead of letting a cascade quietly remove records.
     */
    public static function inUse(string $why): QueryException
    {
        return new QueryException(DB::getDefaultConnection(), $why, [], new \RuntimeException($why));
    }
}
