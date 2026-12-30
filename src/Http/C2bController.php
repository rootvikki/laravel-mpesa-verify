<?php

namespace Rootvikki\MpesaVerify\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Rootvikki\MpesaVerify\CallbackUrl;
use Rootvikki\MpesaVerify\Contracts\C2bValidator;
use Rootvikki\MpesaVerify\Events\C2bPaymentReceived;
use Rootvikki\MpesaVerify\Models\C2bReceipt;

final class C2bController
{
    public function validatePayment(Request $request, string $token): JsonResponse
    {
        abort_unless(CallbackUrl::check('c2b:validate', $token), 404);
        [$amount, $reference] = $this->read($request);

        $class = config('mpesa-verify.c2b.validator');
        /** @var C2bValidator|null $validator */
        $validator = $class ? app($class) : null;
        $rejection = $validator?->reject($reference, $amount);

        return $rejection === null
            ? new JsonResponse(['ResultCode' => '0', 'ResultDesc' => 'Accepted'])
            : new JsonResponse(['ResultCode' => $rejection, 'ResultDesc' => 'Rejected']);
    }

    public function confirm(Request $request, string $token): JsonResponse
    {
        abort_unless(CallbackUrl::check('c2b:confirm', $token), 404);
        [$amount, $reference] = $this->read($request);

        $transactionId = $request->json('TransID');
        abort_unless(is_string($transactionId) && $transactionId !== '', 422);

        // The unique TransID makes repeated confirmations harmless.
        $receipt = C2bReceipt::createOrFirst(['transaction_id' => $transactionId], [
            'shortcode' => (string) $request->json('BusinessShortCode'),
            'amount' => $amount,
            'reference' => $reference,
            'transaction_time' => substr((string) $request->json('TransTime'), 0, 14),
        ]);

        if ($receipt->wasRecentlyCreated) {
            event(new C2bPaymentReceived($receipt));
        }

        return new JsonResponse(['ResultCode' => '0', 'ResultDesc' => 'Accepted']);
    }

    /** @return array{float, string} */
    private function read(Request $request): array
    {
        $amount = $request->json('TransAmount');
        $reference = $request->json('BillRefNumber') ?? '';

        abort_unless(is_numeric($amount) && $amount > 0 && is_scalar($reference), 422);
        abort_unless((string) $request->json('BusinessShortCode') === (string) config('mpesa-verify.c2b.shortcode'), 422);

        return [(float) $amount, substr((string) $reference, 0, 255)];
    }
}
