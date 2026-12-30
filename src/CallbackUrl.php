<?php

namespace Rootvikki\MpesaVerify;

use Rootvikki\MpesaVerify\Exceptions\MpesaException;

/** Each callback URL carries its own signature, so one leaked URL cannot be used for another payment. */
final class CallbackUrl
{
    public static function token(string $subject): string
    {
        $secret = (string) config('mpesa-verify.callback_secret');

        if (strlen($secret) < 32) {
            throw new MpesaException('Set MPESA_CALLBACK_SECRET to a random string of at least 32 characters.');
        }

        return hash_hmac('sha256', $subject, $secret);
    }

    public static function check(string $subject, string $token): bool
    {
        return hash_equals(self::token($subject), $token);
    }

    public static function stk(string $uuid): string
    {
        return self::make('mpesa-verify.stk', ['uuid' => $uuid, 'token' => self::token('stk:'.$uuid)]);
    }

    public static function c2bValidation(): string
    {
        return self::make('mpesa-verify.c2b.validate', ['token' => self::token('c2b:validate')]);
    }

    public static function c2bConfirmation(): string
    {
        return self::make('mpesa-verify.c2b.confirm', ['token' => self::token('c2b:confirm')]);
    }

    private static function make(string $route, array $parameters): string
    {
        $base = rtrim((string) config('mpesa-verify.callback_base_url'), '/');

        if (! str_starts_with($base, 'https://')) {
            throw new MpesaException('MPESA_CALLBACK_BASE_URL must be a public https:// address.');
        }

        return $base.route($route, $parameters, false);
    }
}
