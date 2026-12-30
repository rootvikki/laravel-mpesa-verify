<?php

namespace Rootvikki\MpesaVerify;

use InvalidArgumentException;

final class PhoneNumber
{
    /** Turns 07…, 01…, 7…, +254… and 254… into 2547XXXXXXXX or 2541XXXXXXXX. */
    public static function normalize(string $phone): string
    {
        $digits = preg_replace('/[\s\-()]/', '', $phone);

        if (! preg_match('/^(?:\+?254|0)?([17]\d{8})$/D', $digits, $match)) {
            throw new InvalidArgumentException('Not a valid Kenyan mobile number.');
        }

        return '254'.$match[1];
    }
}
