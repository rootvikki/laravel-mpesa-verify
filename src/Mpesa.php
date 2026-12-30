<?php

namespace Rootvikki\MpesaVerify;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Rootvikki\MpesaVerify\Enums\PaymentStatus;
use Rootvikki\MpesaVerify\Enums\QueryOutcome;
use Rootvikki\MpesaVerify\Events\PaymentFailed;
use Rootvikki\MpesaVerify\Events\PaymentNeedsReview;
use Rootvikki\MpesaVerify\Events\PaymentSucceeded;
use Rootvikki\MpesaVerify\Exceptions\AmbiguousRequestException;
use Rootvikki\MpesaVerify\Exceptions\MpesaException;
use Rootvikki\MpesaVerify\Jobs\VerifyPayment;
use Rootvikki\MpesaVerify\Models\Payment;

class Mpesa
{
    public function __construct(private readonly DarajaClient $daraja) {}

    /**
     * Prompts the customer to pay. Reusing an idempotency key returns the first payment
     * instead of sending a second prompt.
     *
     * @throws MpesaException when Daraja definitely refused the request
     */
    public function request(
        string $phone,
        int $amount,
        string $reference,
        string $description = 'Payment',
        ?string $idempotencyKey = null,
    ): Payment {
        $phone = PhoneNumber::normalize($phone);

        if ($amount < 1) {
            throw new InvalidArgumentException('The amount must be at least KES 1.');
        }
        if ($reference === '' || strlen($reference) > 12) {
            throw new InvalidArgumentException('The reference must be 1 to 12 characters.');
        }
        if ($description === '' || strlen($description) > 13) {
            throw new InvalidArgumentException('The description must be 1 to 13 characters.');
        }

        $uuid = (string) Str::uuid();
        $callbackUrl = CallbackUrl::stk($uuid);
        $values = [
            'uuid' => $uuid,
            'status' => PaymentStatus::Pending,
            'phone' => $phone,
            'amount' => $amount,
            'reference' => $reference,
            'description' => $description,
        ];

        $payment = $idempotencyKey === null
            ? Payment::create($values)
            : Payment::createOrFirst(['idempotency_key' => $idempotencyKey], $values);

        if (! $payment->wasRecentlyCreated) {
            if ($payment->phone !== $phone || $payment->amount !== $amount || $payment->reference !== $reference) {
                throw new InvalidArgumentException('This idempotency key was already used for a different payment.');
            }

            return $payment;
        }

        try {
            $checkoutId = $this->daraja->stkPush($phone, $amount, $reference, $description, $callbackUrl);
            // Conditional: a very fast callback may have stored the ID already.
            Payment::whereKey($payment->id)->whereNull('checkout_request_id')->update(['checkout_request_id' => $checkoutId]);
        } catch (AmbiguousRequestException $e) {
            // The customer may still have been prompted. Stay pending: the callback URL identifies this payment.
            Log::warning('M-Pesa STK Push outcome unknown', ['payment' => $payment->uuid, 'error' => $e->getMessage()]);
        } catch (MpesaException $e) {
            $payment->update([
                'status' => PaymentStatus::Failed,
                'result_description' => Str::limit($e->getMessage(), 250, ''),
                'settled_at' => now(),
            ]);

            throw $e;
        }

        return $payment->refresh();
    }

    /** Stores what a callback claims, then checks the claim with Daraja. */
    public function recordCallback(string $uuid, string $checkoutId, int|string $resultCode, ?float $amount, ?string $receipt): void
    {
        $events = [];

        $payment = DB::transaction(function () use ($uuid, $checkoutId, $resultCode, $amount, $receipt, &$events) {
            $payment = Payment::where('uuid', $uuid)->lockForUpdate()->firstOrFail();

            if ($payment->checkout_request_id !== null && $payment->checkout_request_id !== $checkoutId) {
                Log::warning('M-Pesa callback ignored: CheckoutRequestID mismatch', ['payment' => $uuid]);

                return null;
            }

            $payment->checkout_request_id = $checkoutId;

            if ((string) $resultCode === '0') {
                $payment->receipt ??= $receipt;
                $payment->callback_amount ??= $amount;

                $problem = match (true) {
                    $payment->status === PaymentStatus::Failed => 'A success callback arrived after the payment had failed.',
                    $receipt !== null && $payment->receipt !== $receipt => 'Two callbacks gave different receipts.',
                    default => $this->conflict($payment),
                };

                if ($problem !== null) {
                    $this->flag($payment, $problem, $events);
                }
            }

            $payment->save();

            return $payment;
        });

        $this->dispatchAll($events);

        if ($payment?->status === PaymentStatus::Pending) {
            VerifyPayment::dispatch($payment->id);
        }
    }

    /** Asks Daraja for the real outcome of a pending payment and settles it at most once. */
    public function verify(Payment $payment): Payment
    {
        $payment->refresh();

        if ($payment->status !== PaymentStatus::Pending || $payment->checkout_request_id === null) {
            return $payment;
        }

        $result = $this->daraja->stkQuery($payment->checkout_request_id);

        if ($result->outcome === QueryOutcome::Processing) {
            return $payment;
        }

        $events = [];

        $payment = DB::transaction(function () use ($payment, $result, &$events) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->status !== PaymentStatus::Pending) {
                return $payment;
            }

            $payment->result_code = $result->code;
            $payment->result_description = Str::limit((string) $result->description, 250, '');

            if ($result->outcome === QueryOutcome::Succeeded) {
                if ($problem = $this->conflict($payment)) {
                    $this->flag($payment, $problem, $events);
                } else {
                    $payment->status = PaymentStatus::Succeeded;
                    $payment->settled_at = now();
                    $events[] = new PaymentSucceeded($payment);
                }
            } elseif ($payment->receipt !== null) {
                $this->flag($payment, 'The callback reported success but Daraja reports failure.', $events);
            } else {
                $payment->status = PaymentStatus::Failed;
                $payment->settled_at = now();
                $events[] = new PaymentFailed($payment);
            }

            $payment->save();

            return $payment;
        });

        $this->dispatchAll($events);

        return $payment;
    }

    /** Hands a payment that could not be resolved automatically to a person. */
    public function markForReview(Payment $payment, string $reason): void
    {
        $events = [];

        DB::transaction(function () use ($payment, $reason, &$events) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->status === PaymentStatus::Pending) {
                $this->flag($payment, $reason, $events);
                $payment->save();
            }
        });

        $this->dispatchAll($events);
    }

    private function conflict(Payment $payment): ?string
    {
        if ($payment->callback_amount !== null && (float) $payment->callback_amount !== (float) $payment->amount) {
            return 'The callback amount does not match the requested amount.';
        }

        if ($payment->receipt !== null
            && Payment::where('receipt', $payment->receipt)->whereKeyNot($payment->id)->exists()) {
            return 'This receipt already belongs to another payment.';
        }

        return null;
    }

    private function flag(Payment $payment, string $reason, array &$events): void
    {
        $changed = $payment->status !== PaymentStatus::NeedsReview;
        $payment->status = PaymentStatus::NeedsReview;
        $payment->result_description = $reason;

        if ($changed) {
            $events[] = new PaymentNeedsReview($payment);
        }
    }

    private function dispatchAll(array $events): void
    {
        foreach ($events as $event) {
            event($event);
        }
    }
}
