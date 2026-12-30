<?php

namespace Rootvikki\MpesaVerify\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Bus\Queueable;
use Rootvikki\MpesaVerify\Exceptions\MpesaException;
use Rootvikki\MpesaVerify\Models\Payment;
use Rootvikki\MpesaVerify\Mpesa;

class VerifyPayment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public readonly int $paymentId) {}

    public function handle(Mpesa $mpesa): void
    {
        $payment = Payment::find($this->paymentId);

        if ($payment === null) {
            return;
        }

        try {
            $mpesa->verify($payment);
        } catch (MpesaException $e) {
            // The payment stays pending and mpesa:reconcile will ask again.
            report($e);
        }
    }
}
