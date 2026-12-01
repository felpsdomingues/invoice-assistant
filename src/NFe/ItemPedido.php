<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

final class ItemPedido
{
    public function __construct(
        public readonly int $nItem,
        public readonly string $codigo,
        public readonly string $descricao,
        public readonly string $ncm,
        public readonly ?string $cfop,
        public readonly string $unidade,
        public readonly float $quantidade,
        public readonly float $valorUnitario,
        public readonly float $valorProduto,
        public readonly float $valorDesconto,
        public readonly float $valorFrete,
        public readonly int $origem,
        public readonly ?string $csosn,
        public readonly ?string $cst,
        public readonly ?float $pIcms,
        public readonly string $gtin,
        public readonly ?Difal $difal,
    ) {
    }
}
