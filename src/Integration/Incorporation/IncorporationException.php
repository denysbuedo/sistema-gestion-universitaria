<?php
declare(strict_types=1);

namespace App\Integration\Incorporation;

final class IncorporationException extends \RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        // Never attach the HTTP/signing exception: it may contain credentials or PII.
        parent::__construct('No fue posible completar la operación institucional. Referencia: '.$reason);
    }
}
