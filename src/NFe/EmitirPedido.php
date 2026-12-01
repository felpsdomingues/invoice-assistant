<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

final class EmitirPedido
{
    /**
     * @param list<ItemPedido> $itens
     */
    public function __construct(
        public readonly string $naturezaOperacao,
        public readonly int $serie,
        public readonly int $numero,
        public readonly Destinatario $destinatario,
        public readonly array $itens,
        public readonly ?string $cfop,
        public readonly string $tPag,
        public readonly ?string $xPag,
        public readonly int $indPag,
        public readonly ?string $infCpl,
        public readonly int $indFinal,
        public readonly ?Difal $difal,
    ) {
    }

    public function withNumero(int $numero): self
    {
        return new self(
            $this->naturezaOperacao,
            $this->serie,
            $numero,
            $this->destinatario,
            $this->itens,
            $this->cfop,
            $this->tPag,
            $this->xPag,
            $this->indPag,
            $this->infCpl,
            $this->indFinal,
            $this->difal,
        );
    }
}
