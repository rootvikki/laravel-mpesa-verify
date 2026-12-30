<?php

namespace Rootvikki\MpesaVerify\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Rootvikki\MpesaVerify\CallbackUrl;
use Rootvikki\MpesaVerify\Mpesa;

final class StkCallbackController
{
    public function __invoke(Request $request, Mpesa $mpesa, string $uuid, string $token): JsonResponse
    {
        abort_unless(CallbackUrl::check('stk:'.$uuid, $token), 404);

        $callback = $request->json('Body.stkCallback');
        $checkoutId = $callback['CheckoutRequestID'] ?? null;
        $resultCode = $callback['ResultCode'] ?? null;

        abort_unless(is_string($checkoutId) && $checkoutId !== '' && (is_int($resultCode) || is_string($resultCode)), 422);

        $items = $callback['CallbackMetadata']['Item'] ?? [];
        $items = is_array($items) ? array_column($items, 'Value', 'Name') : [];
        $amount = $items['Amount'] ?? null;
        $receipt = $items['MpesaReceiptNumber'] ?? null;

        $mpesa->recordCallback(
            $uuid,
            $checkoutId,
            $resultCode,
            is_numeric($amount) ? (float) $amount : null,
            is_string($receipt) && $receipt !== '' ? $receipt : null,
        );

        return new JsonResponse(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
