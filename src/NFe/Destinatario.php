<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

final class Destinatario
{
    public function __construct(
        public readonly string $documento,
        public readonly string $tipoDocumento,
        public readonly string $nome,
        public readonly int $indicadorIe,
        public readonly ?string $ie,
        public readonly ?string $email,
        public readonly Endereco $endereco,
    ) {
    }
}
