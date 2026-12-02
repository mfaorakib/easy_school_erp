<?php

namespace Modules\QuestionBank\Support;

use Illuminate\Database\QueryException;

/**
 * Thrown by a controller's beforeForceDelete() when deleting a record for good
 * would cascade into other people's data (a student's answers, an exam's
 * question list ...).
 *
 * It extends QueryException because that is what App\Core\Concerns\ManagesTrash
 * already turns into the friendly "still used by other records" flash, for both
 * the single and the bulk force-delete.
 */
class StillInUse extends QueryException
{
    public function __construct(string $reason)
    {
        parent::__construct('guard', $reason, [], new \RuntimeException($reason));
    }
}
