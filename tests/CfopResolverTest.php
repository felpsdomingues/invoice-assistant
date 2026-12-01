<?php

declare(strict_types=1);

namespace InvoiceEngine\Tests;

use InvoiceEngine\Fiscal\CfopResolver;
use InvoiceEngine\Http\ApiException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CfopResolverTest extends TestCase
{
    public function testMesmaUfUsaCinco(): void
    {
        $decisao = (new CfopResolver('5102', '6102'))->resolve('SP', 'sp', null, '');

        $this->assertSame('5102', $decisao->cfop);
        $this->assertSame(1, $decisao->idDest);
        $this->assertTrue($decisao->mesmaUf);
        $this->assertSame('config_mesma_uf', $decisao->origem);
    }

    public function testUfDiferenteUsaSeis(): void
    {
        $decisao = (new CfopResolver('5102', '6102'))->resolve('SP', 'RJ', null, '');

        $this->assertSame('6102', $decisao->cfop);
        $this->assertSame(2, $decisao->idDest);
        $this->assertFalse($decisao->mesmaUf);
        $this->assertSame('config_outra_uf', $decisao->origem);
    }

    public function testDefaultsConfiguraveis(): void
    {
        $resolver = new CfopResolver('5.101', '6101');

        $this->assertSame('5101', $resolver->resolve('MG', 'MG', null, '')->cfop);
        $this->assertSame('6101', $resolver->resolve('MG', 'BA', null, '')->cfop);
    }

    public function testOverrideCompativel(): void
    {
        $decisao = (new CfopResolver('5102', '6102'))->resolve('SP', 'RJ', '6108', 'override_pedido');

        $this->assertSame('6108', $decisao->cfop);
        $this->assertSame('override_pedido', $decisao->origem);
    }

    public function testOverrideDoGrupoErrado(): void
    {
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('6.xxx');

        (new CfopResolver('5102', '6102'))->resolve('SP', 'RJ', '5102', 'override_pedido');
    }

    public function testNaoAceitaCfopDeEntrada(): void
    {
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('não é de venda');

        (new CfopResolver('5102', '6102'))->resolve('SP', 'SP', '1102', 'override_pedido');
    }

    public function testRejeitaDefaultForaDoGrupo(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CfopResolver('1102', '6102');
    }
}
