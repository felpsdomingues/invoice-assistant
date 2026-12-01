<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

final class Endereco
{
    public function __construct(
        public readonly string $logradouro,
        public readonly string $numero,
        public readonly ?string $complemento,
        public readonly string $bairro,
        public readonly string $codigoMunicipio,
        public readonly string $municipio,
        public readonly string $uf,
        public readonly string $cep,
        public readonly ?string $telefone,
    ) {
    }
}
