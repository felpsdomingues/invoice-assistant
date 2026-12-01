<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

interface NFeAuthorizer
{
    public function authorize(string $xml): AuthorizationResult;
}
