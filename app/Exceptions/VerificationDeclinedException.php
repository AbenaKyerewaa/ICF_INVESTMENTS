<?php

namespace App\Exceptions;

use App\Models\Transfer;
use DomainException;

class VerificationDeclinedException extends DomainException
{
    public function __construct(public readonly Transfer $transfer, string $message = '')
    {
        parent::__construct($message);
    }
}
