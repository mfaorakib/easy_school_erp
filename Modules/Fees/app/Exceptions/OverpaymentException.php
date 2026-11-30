<?php

namespace Modules\Fees\Exceptions;

use DomainException;

/**
 * Raised when an online payment would take more than what a student still
 * owes — either when the guardian starts it or when it is finally confirmed.
 *
 * The amount used to come straight from a hidden form field and was never
 * compared with the balance, so an edited field turned a 280 due into a
 * 999,999 receipt.
 */
class OverpaymentException extends DomainException
{
    public function __construct(public readonly float $outstanding, string $message)
    {
        parent::__construct($message);
    }

    public static function exceeding(float $amount, float $outstanding): self
    {
        return $outstanding <= 0
            ? new self(0.0, 'Nothing is outstanding on this fee.')
            : new self($outstanding, 'Amount exceeds the outstanding balance ('.number_format($outstanding, 2, '.', '').').');
    }
}
