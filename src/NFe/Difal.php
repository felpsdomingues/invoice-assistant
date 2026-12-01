<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

final class Difal
{
    public function __construct(
        public readonly float $pIcmsUfDest,
        public readonly float $pIcmsInter,
        public readonly float $pFcpUfDest,
    ) {
    }
}
