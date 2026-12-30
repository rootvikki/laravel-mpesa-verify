<?php

namespace Rootvikki\MpesaVerify;

use Rootvikki\MpesaVerify\Enums\QueryOutcome;

final readonly class QueryResult
{
    public function __construct(
        public QueryOutcome $outcome,
        public ?string $code = null,
        public ?string $description = null,
    ) {}
}
