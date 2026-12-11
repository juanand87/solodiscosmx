<?php
namespace App\Services;

class MusiclabRateLimit extends \RuntimeException
{
    public function __construct(public readonly int $retryAfter = 60, ?\Throwable $previous = null)
    {
        parent::__construct('Musiclab respondió HTTP 429. Se conserva el avance para reintentar.', 0, $previous);
    }
}
