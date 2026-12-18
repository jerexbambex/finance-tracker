<?php

namespace App\Exceptions;

use App\Models\Transaction;
use RuntimeException;

/** The bill's due date already has its payment recorded: this one would count it twice. */
class BillAlreadyPaid extends RuntimeException
{
    public function __construct(public readonly Transaction $payment)
    {
        parent::__construct(sprintf(
            'This bill is already paid: %s on %s.',
            $payment->description,
            $payment->transaction_date?->format('j M Y'),
        ));
    }
}
