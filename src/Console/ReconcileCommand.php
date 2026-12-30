<?php

namespace Rootvikki\MpesaVerify\Console;

use Illuminate\Console\Command;
use Rootvikki\MpesaVerify\Enums\PaymentStatus;
use Rootvikki\MpesaVerify\Exceptions\MpesaException;
use Rootvikki\MpesaVerify\Models\Payment;
use Rootvikki\MpesaVerify\Mpesa;

class ReconcileCommand extends Command
{
    protected $signature = 'mpesa:reconcile {--limit=50 : The most payments to check in one run}';

    protected $description = 'Ask Daraja about payments whose callback has not settled them';

    public function handle(Mpesa $mpesa): int
    {
        $errors = 0;
        $reviewBefore = now()->subMinutes((int) config('mpesa-verify.reconcile.review_after_minutes'));

        $payments = Payment::where('status', PaymentStatus::Pending)
            ->where('created_at', '<=', now()->subSeconds((int) config('mpesa-verify.reconcile.after_seconds')))
            ->oldest('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->get();

        foreach ($payments as $payment) {
            try {
                $payment = $mpesa->verify($payment);
            } catch (MpesaException $e) {
                $errors++;
                report($e);
            }

            if ($payment->status === PaymentStatus::Pending && $payment->created_at <= $reviewBefore) {
                $mpesa->markForReview($payment, 'No final result from Daraja in time.');
            }
        }

        $this->info("Checked {$payments->count()} payment(s), {$errors} error(s).");

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
