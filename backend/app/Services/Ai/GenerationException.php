<?php

namespace App\Services\Ai;

class GenerationException extends \RuntimeException
{
    /** 다시 시도해도 소용없는 오류(키 없음 등)는 retryable=false */
    public function __construct(string $message, public readonly bool $retryable = true)
    {
        parent::__construct($message);
    }
}
