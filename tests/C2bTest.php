<?php

namespace Rootvikki\MpesaVerify\Tests;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Rootvikki\MpesaVerify\CallbackUrl;
use Rootvikki\MpesaVerify\Contracts\C2bValidator;
use Rootvikki\MpesaVerify\Events\C2bPaymentReceived;
use Rootvikki\MpesaVerify\Models\C2bReceipt;

class C2bTest extends TestCase
{
    private array $body = [
        'TransID' => 'RKTQDM7W6S', 'TransTime' => '20261231015800', 'TransAmount' => '250.00',
        'BusinessShortCode' => '600984', 'BillRefNumber' => 'ACC-9', 'MSISDN' => 'masked',
    ];

    public function test_repeated_confirmations_are_stored_once(): void
    {
        Event::fake([C2bPaymentReceived::class]);
        $path = parse_url(CallbackUrl::c2bConfirmation(), PHP_URL_PATH);

        $this->postJson($path, $this->body)->assertOk();
        $this->postJson($path, $this->body)->assertOk();

        $this->assertSame('250.00', C2bReceipt::sole()->amount);
        Event::assertDispatchedTimes(C2bPaymentReceived::class, 1);
    }

    public function test_bad_confirmations_are_refused(): void
    {
        $path = parse_url(CallbackUrl::c2bConfirmation(), PHP_URL_PATH);

        $this->postJson($path.'x', $this->body)->assertNotFound();
        $this->postJson($path, ['BusinessShortCode' => '1'] + $this->body)->assertUnprocessable();
        $this->postJson($path, ['TransAmount' => 'x'] + $this->body)->assertUnprocessable();
        $this->assertSame(0, C2bReceipt::count());
    }

    public function test_the_validator_decides(): void
    {
        $path = parse_url(CallbackUrl::c2bValidation(), PHP_URL_PATH);
        $this->postJson($path, $this->body)->assertJson(['ResultCode' => '0']);

        config(['mpesa-verify.c2b.validator' => RejectEverything::class]);
        $this->postJson($path, $this->body)->assertJson(['ResultCode' => 'C2B00012']);
    }

    public function test_it_registers_urls(): void
    {
        $this->fakeMpesa();
        $this->artisan('mpesa:register-urls')->assertSuccessful();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'registerurl')
            && $r['ShortCode'] === '600984' && $r['ConfirmationURL'] === CallbackUrl::c2bConfirmation());
    }
}

class RejectEverything implements C2bValidator
{
    public function reject(string $reference, float $amount): ?string
    {
        return 'C2B00012';
    }
}
