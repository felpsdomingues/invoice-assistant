<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

final class AuthorizationResult
{
    public function __construct(
        public readonly bool $authorized,
        public readonly ?string $protocolo,
        public readonly ?string $cStat,
        public readonly ?string $xMotivo,
        public readonly ?string $xmlProc,
        public readonly ?string $chave,
        public readonly string $rawResponse,
    ) {
    }
}
