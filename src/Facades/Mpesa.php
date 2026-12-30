<?php

namespace Rootvikki\MpesaVerify\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Rootvikki\MpesaVerify\Models\Payment request(string $phone, int $amount, string $reference, string $description = 'Payment', ?string $idempotencyKey = null)
 * @method static \Rootvikki\MpesaVerify\Models\Payment verify(\Rootvikki\MpesaVerify\Models\Payment $payment)
 */
class Mpesa extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Rootvikki\MpesaVerify\Mpesa::class;
    }
}
