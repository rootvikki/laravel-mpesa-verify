<?php

namespace Rootvikki\MpesaVerify\Models;

use Illuminate\Database\Eloquent\Model;
use Rootvikki\MpesaVerify\Enums\PaymentStatus;

class Payment extends Model
{
    protected $table = 'mpesa_payments';

    protected $guarded = [];

    /** Kept out of JSON responses and logs. */
    protected $hidden = ['phone'];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'integer',
            'callback_amount' => 'decimal:2',
            'settled_at' => 'datetime',
        ];
    }
}
