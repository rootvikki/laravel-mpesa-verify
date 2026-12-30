<?php

namespace Rootvikki\MpesaVerify\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    /** The evidence conflicts or never arrived. A person should check the M-Pesa portal. */
    case NeedsReview = 'needs_review';
}
