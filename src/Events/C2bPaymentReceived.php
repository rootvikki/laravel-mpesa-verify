<?php

namespace Rootvikki\MpesaVerify\Events;

use Rootvikki\MpesaVerify\Models\C2bReceipt;

final class C2bPaymentReceived
{
    public function __construct(public readonly C2bReceipt $receipt) {}
}
