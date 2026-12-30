<?php

namespace Rootvikki\MpesaVerify\Exceptions;

/** The request may or may not have reached Daraja, so it is not safe to send it again. */
class AmbiguousRequestException extends MpesaException {}
