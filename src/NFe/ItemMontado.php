<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

final class ItemMontado
{
    public function __construct(
        public readonly int $item,
        public readonly string $cfop,
        public readonly string $origemCfop,
        public readonly float $vProd,
    ) {
    }

    /**
     * @return array{item: int, cfop: string, origem_cfop: string, v_prod: float}
     */
    public function toArray(): array
    {
        return [
            'item' => $this->item,
            'cfop' => $this->cfop,
            'origem_cfop' => $this->origemCfop,
            'v_prod' => $this->vProd,
        ];
    }
}
