<?php

namespace Rootvikki\MpesaVerify;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Rootvikki\MpesaVerify\Enums\QueryOutcome;
use Rootvikki\MpesaVerify\Exceptions\AmbiguousRequestException;
use Rootvikki\MpesaVerify\Exceptions\MpesaException;

class DarajaClient
{
    /** Sends the prompt and returns Daraja's CheckoutRequestID. Never retries by itself. */
    public function stkPush(string $phone, int $amount, string $reference, string $description, string $callbackUrl): string
    {
        $shortcode = $this->setting('stk.shortcode');
        $till = $this->setting('stk.type') === 'till';
        $payload = $this->signature($shortcode) + [
            'TransactionType' => $till ? 'CustomerBuyGoodsOnline' : 'CustomerPayBillOnline',
            'Amount' => $amount,
            'PartyA' => $phone,
            'PartyB' => $till ? $this->setting('stk.till') : $shortcode,
            'PhoneNumber' => $phone,
            'CallBackURL' => $callbackUrl,
            'AccountReference' => $reference,
            'TransactionDesc' => $description,
        ];

        // Outside the try: if this fails, no prompt was sent, so the failure is not ambiguous.
        $request = $this->authorized();

        try {
            $response = $request->post('/mpesa/stkpush/v1/processrequest', $payload);
        } catch (ConnectionException $e) {
            throw new AmbiguousRequestException('No reply from Daraja to the STK Push.', previous: $e);
        }

        if ($response->serverError()) {
            throw new AmbiguousRequestException('Daraja returned HTTP '.$response->status().' to the STK Push.');
        }

        $this->forgetTokenIfRejected($response);

        if ($response->failed() || (string) $response->json('ResponseCode', '0') !== '0') {
            throw new MpesaException('Daraja refused the STK Push: '.$this->reason($response));
        }

        $id = $response->json('CheckoutRequestID');

        if (! is_string($id) || $id === '') {
            throw new AmbiguousRequestException('Daraja accepted the STK Push without a CheckoutRequestID.');
        }

        return $id;
    }

    public function stkQuery(string $checkoutRequestId): QueryResult
    {
        $response = $this->send('/mpesa/stkpushquery/v1/query', $this->signature($this->setting('stk.shortcode')) + [
            'CheckoutRequestID' => $checkoutRequestId,
        ]);

        // Daraja reports an unfinished payment as an HTTP error with this message.
        if (str_contains(strtolower((string) $response->json('errorMessage')), 'being processed')) {
            return new QueryResult(QueryOutcome::Processing);
        }

        $code = $response->json('ResultCode');

        if ($response->failed() || $code === null || $code === '') {
            throw new MpesaException('The STK status query failed: '.$this->reason($response));
        }

        $code = (string) $code;
        $outcome = match ($code) {
            '0' => QueryOutcome::Succeeded,
            '4999' => QueryOutcome::Processing,
            default => QueryOutcome::Failed,
        };

        return new QueryResult($outcome, $code, $response->json('ResultDesc'));
    }

    public function registerC2bUrls(string $validationUrl, string $confirmationUrl): void
    {
        $response = $this->send('/mpesa/c2b/v2/registerurl', [
            'ShortCode' => $this->setting('c2b.shortcode'),
            'ResponseType' => $this->setting('c2b.response_type'),
            'ConfirmationURL' => $confirmationUrl,
            'ValidationURL' => $validationUrl,
        ]);

        if ($response->failed() || (string) $response->json('ResponseCode', '0') !== '0' || $response->json('errorCode')) {
            throw new MpesaException('Daraja refused the C2B URLs: '.$this->reason($response));
        }
    }

    private function send(string $path, array $payload): Response
    {
        try {
            $response = $this->authorized()->post($path, $payload);
        } catch (ConnectionException $e) {
            throw new MpesaException('Could not reach Daraja.', previous: $e);
        }

        $this->forgetTokenIfRejected($response);

        return $response;
    }

    private function authorized(): PendingRequest
    {
        $token = Cache::get($this->tokenKey());

        if (! $token) {
            try {
                $response = $this->http()
                    ->withBasicAuth($this->setting('consumer_key'), $this->setting('consumer_secret'))
                    ->get('/oauth/v1/generate', ['grant_type' => 'client_credentials']);
            } catch (ConnectionException $e) {
                throw new MpesaException('Could not reach Daraja for an access token.', previous: $e);
            }

            $token = $response->json('access_token');

            if ($response->failed() || ! $token) {
                throw new MpesaException('Daraja refused the consumer key or secret (HTTP '.$response->status().').');
            }

            Cache::put($this->tokenKey(), $token, max(1, (int) $response->json('expires_in', 3599) - 60));
        }

        return $this->http()->withToken($token);
    }

    private function http(): PendingRequest
    {
        $host = match ($this->setting('environment')) {
            'production' => 'https://api.safaricom.co.ke',
            'sandbox' => 'https://sandbox.safaricom.co.ke',
            default => throw new MpesaException('MPESA_ENV must be "sandbox" or "production".'),
        };

        return Http::baseUrl($host)->acceptJson()->asJson()->timeout((int) config('mpesa-verify.timeout', 20));
    }

    private function signature(string $shortcode): array
    {
        $timestamp = now('Africa/Nairobi')->format('YmdHis');

        return [
            'BusinessShortCode' => $shortcode,
            'Password' => base64_encode($shortcode.$this->setting('stk.passkey').$timestamp),
            'Timestamp' => $timestamp,
        ];
    }

    private function forgetTokenIfRejected(Response $response): void
    {
        if ($response->status() === 401 || $response->json('errorCode') === '404.001.03') {
            Cache::forget($this->tokenKey());
        }
    }

    private function tokenKey(): string
    {
        return 'mpesa-verify:token:'.hash('sha256', $this->setting('environment').'|'.$this->setting('consumer_key'));
    }

    private function reason(Response $response): string
    {
        return $response->json('errorMessage')
            ?? $response->json('ResponseDescription')
            ?? 'HTTP '.$response->status();
    }

    private function setting(string $key): string
    {
        $value = config('mpesa-verify.'.$key);

        if ($value === null || $value === '') {
            throw new MpesaException("Missing setting: mpesa-verify.{$key}");
        }

        return (string) $value;
    }
}
