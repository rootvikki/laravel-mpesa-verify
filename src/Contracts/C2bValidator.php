<?php

namespace Rootvikki\MpesaVerify\Contracts;

interface C2bValidator
{
    /** Return null to accept, or a Daraja rejection code such as "C2B00012" (invalid account number). */
    public function reject(string $reference, float $amount): ?string;
}
