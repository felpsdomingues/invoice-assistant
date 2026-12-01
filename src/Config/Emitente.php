<?php

declare(strict_types=1);

namespace InvoiceEngine\Config;

final class Emitente
{
    public function __construct(
        public readonly string $cnpj,
        public readonly string $ie,
        public readonly string $razao,
        public readonly ?string $fantasia,
        public readonly int $crt,
        public readonly string $uf,
        public readonly string $cMun,
        public readonly string $municipio,
        public readonly string $logradouro,
        public readonly string $numero,
        public readonly ?string $complemento,
        public readonly string $bairro,
        public readonly string $cep,
        public readonly ?string $fone,
    ) {
    }

    public function completo(): bool
    {
        return $this->camposAusentes() === [];
    }

    /**
     * @return list<string>
     */
    public function camposAusentes(): array
    {
        $mapa = [
            'NFE_EMIT_CNPJ' => $this->cnpj,
            'NFE_EMIT_IE' => $this->ie,
            'NFE_EMIT_RAZAO' => $this->razao,
            'NFE_EMIT_UF' => $this->uf,
            'NFE_EMIT_CMUN' => $this->cMun,
            'NFE_EMIT_MUNICIPIO' => $this->municipio,
            'NFE_EMIT_LOGRADOURO' => $this->logradouro,
            'NFE_EMIT_NUMERO' => $this->numero,
            'NFE_EMIT_BAIRRO' => $this->bairro,
            'NFE_EMIT_CEP' => $this->cep,
        ];
        $ausentes = [];
        foreach ($mapa as $chave => $valor) {
            if (trim($valor) === '') {
                $ausentes[] = $chave;
            }
        }

        return $ausentes;
    }
}
