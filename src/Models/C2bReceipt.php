<?php

namespace Rootvikki\MpesaVerify\Models;

use Illuminate\Database\Eloquent\Model;

class C2bReceipt extends Model
{
    protected $table = 'mpesa_c2b_receipts';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
