<?php

namespace App\Services;

use RuntimeException;

class MailPoetApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $mailpoetCode = 0,
    ) {
        parent::__construct($message);
    }
}
