<?php

namespace Modules\Inventory\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Services\InventoryService;

/**
 * For a stock movement that posted an Accounting entry (a purchase or a sale).
 * Moving the movement to the trash voids that entry (and any return adjustments
 * posted against it); restoring the movement brings them back — so a deleted
 * receive/sale never leaves a phantom expense/income behind, and Restore
 * re-applies it exactly.
 *
 * The model supplies the accounting source key via ledgerSource().
 */
trait SyncsLedgerEntry
{
    /** The `source_module` this movement posts under (e.g. "inventory_receive"). */
    abstract public static function ledgerSource(): string;

    protected static function bootSyncsLedgerEntry(): void
    {
        static::deleted(function (Model $movement) {
            // A permanent delete only ever happens to a row that is already in the
            // trash, whose entry was voided when it got there.
            if (method_exists($movement, 'isForceDeleting') && $movement->isForceDeleting()) {
                return;
            }

            app(InventoryService::class)->voidLedgerEntry(static::ledgerSource(), (int) $movement->getKey());
        });

        static::restored(function (Model $movement) {
            app(InventoryService::class)->reviveLedgerEntry(static::ledgerSource(), (int) $movement->getKey());
        });
    }
}
