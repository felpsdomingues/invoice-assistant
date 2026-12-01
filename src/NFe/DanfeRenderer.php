<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

use NFePHP\DA\NFe\Danfe;
use RuntimeException;

final class DanfeRenderer
{
    public function __construct(private readonly int $tpAmb = 2)
    {
    }

    public function render(string $xml): string
    {
        $danfe = new Danfe($xml);
        $danfe->creditsIntegratorFooter($this->tpAmb === 2 ? 'Homologacao tpAmb=2 — sem valor fiscal' : 'Retail Co STORE — NF-e', false);
        $pdf = $danfe->render('');
        if (!is_string($pdf) || !str_starts_with($pdf, '%PDF')) {
            throw new RuntimeException('sped-da não devolveu um PDF.');
        }

        return $pdf;
    }
}
