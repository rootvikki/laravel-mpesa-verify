<?php

namespace Rootvikki\MpesaVerify\Events;

use Rootvikki\MpesaVerify\Models\Payment;

final class PaymentFailed
{
    public function __construct(public readonly Payment $payment) {}
}
