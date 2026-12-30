# Laravel M-Pesa Verify

M-Pesa STK Push and C2B for Laravel. It never marks an STK payment as paid because a callback said so: it asks Daraja first.

> **Status: early version.** The automated tests use fake Daraja responses. It has not yet been tested against the Daraja sandbox or with real payments.

## What it handles

| Problem | What happens |
|---|---|
| The callback never arrives | `mpesa:reconcile` asks Daraja for the result |
| The callback arrives twice | The payment settles once |
| Someone forges a callback | The signed URL blocks it, and Daraja is asked anyway |
| The amount or receipt doesn't add up | The payment is marked `needs_review` |
| The STK request times out | It stays pending, and is never sent again automatically |
| The customer double-clicks "Pay" | An idempotency key prevents a second prompt |

## Install

Requires PHP 8.2+ and Laravel 12.

```bash
composer config repositories.mpesa-verify vcs https://github.com/rootvikki/laravel-mpesa-verify
composer require rootvikki/laravel-mpesa-verify:dev-main
php artisan migrate
```

```dotenv
MPESA_ENV=sandbox
MPESA_CONSUMER_KEY=
MPESA_CONSUMER_SECRET=
MPESA_SHORTCODE=174379
MPESA_PASSKEY=
MPESA_CALLBACK_SECRET=        # php -r "echo bin2hex(random_bytes(32));"
MPESA_CALLBACK_BASE_URL=https://your-public-address
```

For a till, set `MPESA_TYPE=till`, put the store number in `MPESA_SHORTCODE` and the till number in `MPESA_TILL`.

Schedule reconciliation in `routes/console.php`. **This is required**, because it is what recovers lost callbacks:

```php
Schedule::command('mpesa:reconcile')->everyMinute()->withoutOverlapping();
```

Run a real queue worker in production. With the `sync` queue, Safaricom has to wait while the package queries Daraja.

## Take a payment

```php
use Rootvikki\MpesaVerify\Facades\Mpesa;

$payment = Mpesa::request(
    phone: '0712345678',
    amount: 1500,
    reference: 'INV-1042',              // up to 12 characters
    description: 'Shoes',               // up to 13 characters
    idempotencyKey: "order-{$order->id}-attempt-1",
);
```

`$payment->status` starts as `pending`. If a payment fails and the customer tries again, use a new key.

Listen for the result:

```php
use Rootvikki\MpesaVerify\Events\PaymentSucceeded;

Event::listen(function (PaymentSucceeded $event) {
    Order::where('invoice', $event->payment->reference)->update(['paid' => true]);
});
```

There are also `PaymentFailed` and `PaymentNeedsReview`. Do not deliver goods for a payment in review until someone has checked the M-Pesa portal.

Events are sent after the database is updated. If the server crashes between the two, an event can be missed, so treat the `mpesa_payments` table as the source of truth.

## C2B

```bash
php artisan mpesa:register-urls
```

Listen for `C2bPaymentReceived`. Repeated confirmations are stored once. To accept or reject payments, set `c2b.validator` to a class implementing `C2bValidator`.

**C2B confirmations are not checked with Daraja.** They rely on the signed URL, so compare them with your M-Pesa statement.

## Test your app

```php
use Rootvikki\MpesaVerify\Testing\FakesMpesa;

public function test_checkout(): void
{
    $this->fakeMpesa();                    // or fakeMpesa(1032) for a cancelled payment
    $payment = Mpesa::request('0712345678', 100, 'INV-1');
    $this->sendStkCallback($payment)->assertOk();

    $this->assertSame(PaymentStatus::Succeeded, $payment->refresh()->status);
}
```

## Limits

- Daraja's status query does not return the receipt or amount. Those come from the callback, so `receipt` is empty if the callback was lost.
- Callback URLs contain a signature. Keep them out of logs you share.
- Phone numbers are stored in plain text, but left out of JSON output.
- B2C, B2B and reversals are not included.

## Licence

MIT. This project is not affiliated with or endorsed by Safaricom.
