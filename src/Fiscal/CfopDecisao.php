<?php

declare(strict_types=1);

namespace InvoiceEngine\Fiscal;

final class CfopDecisao
{
    public function __construct(
        public readonly string $cfop,
        public readonly int $idDest,
        public readonly bool $mesmaUf,
        public readonly string $origem,
    ) {
    }
}
