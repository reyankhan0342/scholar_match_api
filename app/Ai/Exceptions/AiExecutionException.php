<?php

namespace App\Ai\Exceptions;

use RuntimeException;
use Throwable;

class AiExecutionException extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('AI provider request failed.', previous: $previous);
    }
}
