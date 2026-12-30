<?php

namespace Rootvikki\MpesaVerify\Testing;

use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Rootvikki\MpesaVerify\CallbackUrl;
use Rootvikki\MpesaVerify\Models\Payment;

/** Use in your application's feature tests to run whole payments without the sandbox. */
trait FakesMpesa
{
    /** @param int|string|null $queryResult Daraja's ResultCode for the status query, or null for "still processing" */
    protected function fakeMpesa(int|string|null $queryResult = 0): void
    {
        $sent = 0;

        Http::fake([
            '*/oauth/v1/generate*' => Http::response(['access_token' => 'fake-token', 'expires_in' => '3599']),
            '*/mpesa/stkpush/v1/processrequest' => function () use (&$sent) {
                return Http::response(['ResponseCode' => '0', 'CheckoutRequestID' => 'ws_CO_fake_'.++$sent]);
            },
            '*/mpesa/stkpushquery/v1/query' => $queryResult === null
                ? Http::response(['errorCode' => '500.001.1001', 'errorMessage' => 'The transaction is being processed'], 500)
                : Http::response(['ResponseCode' => '0', 'ResultCode' => (string) $queryResult, 'ResultDesc' => 'Fake result']),
            '*/mpesa/c2b/v2/registerurl' => Http::response(['ResponseCode' => '0', 'ResponseDescription' => 'Success']),
        ]);
    }

    /** Sends your app the callback Safaricom would send. */
    protected function sendStkCallback(Payment $payment, int $resultCode = 0, ?int $amount = null, string $receipt = 'TEST123456'): TestResponse
    {
        $callback = [
            'MerchantRequestID' => 'fake-merchant-request',
            'CheckoutRequestID' => $payment->checkout_request_id ?? 'ws_CO_fake_late',
            'ResultCode' => $resultCode,
            'ResultDesc' => 'Fake callback',
        ];

        if ($resultCode === 0) {
            $callback['CallbackMetadata']['Item'] = [
                ['Name' => 'Amount', 'Value' => $amount ?? $payment->amount],
                ['Name' => 'MpesaReceiptNumber', 'Value' => $receipt],
                ['Name' => 'PhoneNumber', 'Value' => (int) $payment->phone],
            ];
        }

        return $this->postJson(
            parse_url(CallbackUrl::stk($payment->uuid), PHP_URL_PATH),
            ['Body' => ['stkCallback' => $callback]],
        );
    }
}
