<?php

namespace Modules\Fees\Support;

use Illuminate\Database\QueryException;

/**
 * Small rules about HOW money arrived, shared by the admin collect screen, the
 * "confirm payment" queue and (should it want them) the guardian portal.
 */
final class PaymentChannel
{
    /** Cash is handed over in person: there is no bank/wallet transaction to quote. */
    public static function isCash(?string $methodName): bool
    {
        return strcasecmp(trim((string) $methodName), 'cash') === 0;
    }

    /** Every non-cash method (bank, bKash, cheque ...) leaves a transaction reference that must be recorded. */
    public static function needsReference(?string $methodName): bool
    {
        return ! self::isCash($methodName);
    }

    /**
     * A force-delete that must be refused because other records still depend on the
     * row. ManagesTrash turns a QueryException into the friendly "still in use"
     * message, so a guard throws this instead of letting the database cascade-delete
     * ledger rows (fee_masters/assignments/payments are cascadeOnDelete).
     */
    public static function inUse(string $why): QueryException
    {
        return new QueryException('mysql', 'delete refused: '.$why, [], new \RuntimeException($why));
    }
}
