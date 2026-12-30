<?php

namespace Rootvikki\MpesaVerify\Enums;

enum QueryOutcome
{
    case Succeeded;
    case Failed;
    case Processing;
}
