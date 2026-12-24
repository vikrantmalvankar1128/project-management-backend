<?php

namespace App\Exceptions;

use Exception;

class JiraException extends Exception
{
    public function __construct(string $message, private int $status = 400)
    {
        parent::__construct($message, $status);
    }

    public function status(): int
    {
        return $this->status >= 400 && $this->status < 600 ? $this->status : 400;
    }
}
