<?php

namespace Rootvikki\MpesaVerify\Tests;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Rootvikki\MpesaVerify\CallbackUrl;
use Rootvikki\MpesaVerify\Enums\PaymentStatus;
use Rootvikki\MpesaVerify\Events\PaymentFailed;
use Rootvikki\MpesaVerify\Events\PaymentNeedsReview;
use Rootvikki\MpesaVerify\Events\PaymentSucceeded;
use Rootvikki\MpesaVerify\Exceptions\MpesaException;
use Rootvikki\MpesaVerify\Facades\Mpesa;
use Rootvikki\MpesaVerify\Models\Payment;
use Rootvikki\MpesaVerify\PhoneNumber;

class StkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([PaymentSucceeded::class, PaymentFailed::class, PaymentNeedsReview::class]);
    }

    private function pay(?string $key = null): Payment
    {
        return Mpesa::request('0712345678', 100, 'INV-1', idempotencyKey: $key);
    }

    public function test_it_sends_the_expected_request(): void
    {
        $this->travelTo('2026-12-31 22:30:00 UTC');
        $this->fakeMpesa();
        $payment = $this->pay();

        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'processrequest')
            && $r['Timestamp'] === '20270101013000'
            && $r['Password'] === base64_encode('174379passkey20270101013000')
            && $r['TransactionType'] === 'CustomerPayBillOnline'
            && $r['PartyA'] === '254712345678'
            && $r['PartyB'] === '174379'
            && $r['CallBackURL'] === CallbackUrl::stk($payment->uuid)
            && ! str_contains($r['CallBackURL'], 'mpesa'));
    }

    public function test_tills_use_the_till_number(): void
    {
        config(['mpesa-verify.stk.type' => 'till', 'mpesa-verify.stk.till' => '555']);
        $this->fakeMpesa();
        $this->pay();

        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'processrequest')
            && $r['TransactionType'] === 'CustomerBuyGoodsOnline' && $r['PartyB'] === '555');
    }

    public function test_a_confirmed_payment_succeeds_once_even_if_the_callback_repeats(): void
    {
        $this->fakeMpesa();
        $payment = $this->pay();
        $this->sendStkCallback($payment)->assertOk();
        $this->sendStkCallback($payment)->assertOk();

        $this->assertSame(PaymentStatus::Succeeded, $payment->refresh()->status);
        $this->assertSame('TEST123456', $payment->receipt);
        Event::assertDispatchedTimes(PaymentSucceeded::class, 1);
    }

    public function test_a_success_callback_that_daraja_contradicts_is_not_trusted(): void
    {
        $this->fakeMpesa(1032);
        $payment = $this->pay();
        $this->sendStkCallback($payment)->assertOk();

        $this->assertSame(PaymentStatus::NeedsReview, $payment->refresh()->status);
        Event::assertNotDispatched(PaymentSucceeded::class);
        Event::assertDispatchedTimes(PaymentNeedsReview::class, 1);
    }

    public function test_a_failure_callback_that_daraja_contradicts_does_not_lose_the_payment(): void
    {
        $this->fakeMpesa(0);
        $payment = $this->pay();
        $this->sendStkCallback($payment, 1032)->assertOk();

        $this->assertSame(PaymentStatus::Succeeded, $payment->refresh()->status);
    }

    public function test_a_cancelled_payment_fails(): void
    {
        $this->fakeMpesa(1032);
        $payment = $this->pay();
        $this->sendStkCallback($payment, 1032)->assertOk();

        $this->assertSame(PaymentStatus::Failed, $payment->refresh()->status);
        Event::assertDispatchedTimes(PaymentFailed::class, 1);
    }

    public function test_a_wrong_amount_needs_review(): void
    {
        $this->fakeMpesa();
        $payment = $this->pay();
        $this->sendStkCallback($payment, amount: 1)->assertOk();

        $this->assertSame(PaymentStatus::NeedsReview, $payment->refresh()->status);
        Event::assertNotDispatched(PaymentSucceeded::class);
    }

    public function test_a_receipt_cannot_settle_two_payments(): void
    {
        $this->fakeMpesa();
        $this->sendStkCallback($this->pay(), receipt: 'SAME');
        $second = $this->pay();
        $this->sendStkCallback($second, receipt: 'SAME');

        $this->assertSame(PaymentStatus::NeedsReview, $second->refresh()->status);
        Event::assertDispatchedTimes(PaymentSucceeded::class, 1);
    }

    public function test_one_payments_url_does_not_work_for_another(): void
    {
        $this->fakeMpesa();
        $a = $this->pay();
        $b = $this->pay();
        $path = str_replace($a->uuid, $b->uuid, parse_url(CallbackUrl::stk($a->uuid), PHP_URL_PATH));

        $this->postJson($path, [])->assertNotFound();
        $this->assertSame(PaymentStatus::Pending, $b->refresh()->status);
    }

    public function test_malformed_callbacks_are_refused(): void
    {
        $this->fakeMpesa();
        $path = parse_url(CallbackUrl::stk($this->pay()->uuid), PHP_URL_PATH);

        foreach ([[], ['Body' => 'x'], ['Body' => ['stkCallback' => 'x']], ['Body' => ['stkCallback' => ['CheckoutRequestID' => []]]]] as $body) {
            $this->postJson($path, $body)->assertUnprocessable();
        }
    }

    public function test_an_idempotency_key_prevents_a_second_prompt(): void
    {
        $this->fakeMpesa();
        $this->assertTrue($this->pay('order-1')->is($this->pay('order-1')));
        $this->assertCount(1, Http::recorded(fn ($r) => str_ends_with($r->url(), 'processrequest')));

        $this->expectException(InvalidArgumentException::class);
        Mpesa::request('0712345678', 999, 'INV-1', idempotencyKey: 'order-1');
    }

    public function test_a_timeout_stays_pending_and_a_late_callback_still_settles_it(): void
    {
        Http::fake([
            '*/oauth/*' => Http::response(['access_token' => 't', 'expires_in' => '3599']),
            '*/processrequest' => fn () => throw new ConnectionException('timeout'),
            '*/query' => Http::response(['ResponseCode' => '0', 'ResultCode' => '0', 'ResultDesc' => 'ok']),
        ]);
        $payment = $this->pay();
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertNull($payment->checkout_request_id);

        $this->sendStkCallback($payment)->assertOk();
        $this->assertSame(PaymentStatus::Succeeded, $payment->refresh()->status);
    }

    public function test_a_refused_request_fails_and_throws(): void
    {
        Http::fake([
            '*/oauth/*' => Http::response(['access_token' => 't', 'expires_in' => '3599']),
            '*/processrequest' => Http::response(['errorCode' => '400.002.02', 'errorMessage' => 'Bad Request'], 400),
        ]);

        try {
            $this->pay();
            $this->fail('Expected an exception.');
        } catch (MpesaException) {
            $this->assertSame(PaymentStatus::Failed, Payment::sole()->status);
        }
    }

    public function test_reconcile_settles_a_payment_whose_callback_was_lost(): void
    {
        $this->fakeMpesa();
        $payment = $this->pay();
        $this->artisan('mpesa:reconcile')->assertSuccessful();
        $this->assertSame(PaymentStatus::Pending, $payment->refresh()->status);

        $this->travel(2)->minutes();
        $this->artisan('mpesa:reconcile')->assertSuccessful();
        $this->assertSame(PaymentStatus::Succeeded, $payment->refresh()->status);
        $this->assertNull($payment->receipt);

        // The callback turns up late: keep the receipt, but do not announce the payment again.
        $this->sendStkCallback($payment)->assertOk();
        $this->assertSame('TEST123456', $payment->refresh()->receipt);
        Event::assertDispatchedTimes(PaymentSucceeded::class, 1);
    }

    public function test_reconcile_flags_payments_that_never_resolve(): void
    {
        $this->fakeMpesa(null);
        $payment = $this->pay();
        $this->travel(5)->minutes();
        $this->artisan('mpesa:reconcile')->assertSuccessful();
        $this->assertSame(PaymentStatus::Pending, $payment->refresh()->status);

        $this->travel(2)->hours();
        $this->artisan('mpesa:reconcile')->assertSuccessful();
        $this->assertSame(PaymentStatus::NeedsReview, $payment->refresh()->status);
    }

    public function test_a_success_callback_after_failure_needs_review(): void
    {
        $this->fakeMpesa(1037);
        $payment = $this->pay();
        $this->sendStkCallback($payment, 1037);
        $this->sendStkCallback($payment, 0);

        $this->assertSame(PaymentStatus::NeedsReview, $payment->refresh()->status);
    }

    public function test_the_phone_number_is_not_serialized(): void
    {
        $this->fakeMpesa();
        $this->assertStringNotContainsString('254712345678', $this->pay()->toJson());
    }

    public static function phones(): array
    {
        return [['0712345678'], ['712345678'], ['+254712345678'], ['254 712-345-678']];
    }

    #[DataProvider('phones')]
    public function test_phone_formats(string $input): void
    {
        $this->assertSame('254712345678', PhoneNumber::normalize($input));
    }

    public function test_bad_phone_numbers_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PhoneNumber::normalize('0812345678');
    }
}
