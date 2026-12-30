<?php

namespace App\Platform;

use RuntimeException;

/** Only static codes and integer provider codes may be stored or displayed. */
final class ChatError extends RuntimeException
{
    public function __construct(string $code, public bool $retryable = false)
    {
        parent::__construct($code);
    }
}
