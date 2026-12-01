<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

final class NFeMontada
{
    /**
     * @param list<ItemMontado> $itens
     */
    public function __construct(
        public readonly string $xml,
        public readonly string $chave,
        public readonly int $idDest,
        public readonly array $itens,
        public readonly float $vProd,
        public readonly float $vDesc,
        public readonly float $vFrete,
        public readonly float $vNf,
        public readonly string $nomeInformado,
        public readonly string $nomeNoXml,
    ) {
    }
}
