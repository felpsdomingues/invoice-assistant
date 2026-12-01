<?php

declare(strict_types=1);

namespace InvoiceEngine\Tests\Support;

use InvoiceEngine\NFe\AuthorizationResult;
use InvoiceEngine\NFe\NFeAuthorizer;
use RuntimeException;

final class SpyAuthorizer implements NFeAuthorizer
{
    public int $calls = 0;

    public function authorize(string $xml): AuthorizationResult
    {
        $this->calls++;
        throw new RuntimeException('SEFAZ não deve ser chamada sem certificado.');
    }
}
