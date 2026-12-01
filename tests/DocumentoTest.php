<?php

declare(strict_types=1);

namespace InvoiceEngine\Tests;

use InvoiceEngine\Fiscal\Documento;
use PHPUnit\Framework\TestCase;

final class DocumentoTest extends TestCase
{
    public function testCpfECnpjDeExemplo(): void
    {
        $this->assertSame('cpf', Documento::tipo('12345678909'));
        $this->assertSame('cnpj', Documento::tipo('11222333000181'));
        $this->assertNull(Documento::tipo('00000000000'));
        $this->assertSame('12345678909', Documento::digitos('CPF 123 456 789 09'));
    }
}
