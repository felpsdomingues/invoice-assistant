<?php

declare(strict_types=1);

namespace InvoiceEngine\Tests;

use InvoiceEngine\Config\Settings;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    public function testRecusaProducao(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('NFE_PRODUCAO_LIBERADA=1');

        putenv('NFE_TP_AMB=1');
        $_ENV['NFE_TP_AMB'] = '1';
        try {
            Settings::fromEnvironment(dirname(__DIR__));
        } finally {
            putenv('NFE_TP_AMB');
            unset($_ENV['NFE_TP_AMB']);
        }
    }

    public function testProducaoComLiberacao(): void
    {
        foreach (['NFE_TP_AMB' => '1', 'NFE_PRODUCAO_LIBERADA' => '1'] as $k => $v) {
            putenv("$k=$v");
            $_ENV[$k] = $v;
        }
        try {
            $s = Settings::fromEnvironment(dirname(__DIR__));
            $this->assertSame(1, $s->tpAmb);
            $this->assertTrue($s->isProducao());
            $this->assertSame('producao', $s->ambienteLabel());
        } finally {
            foreach (['NFE_TP_AMB', 'NFE_PRODUCAO_LIBERADA'] as $k) {
                putenv($k);
                unset($_ENV[$k]);
            }
        }
    }

    public function testPadraoDeCfopQuandoEnvVazio(): void
    {
        $chaves = [
            'NFE_TP_AMB',
            'NFE_CFOP_VENDA_MESMA_UF',
            'NFE_CFOP_VENDA_OUTRA_UF',
            'NFE_EMIT_CNPJ',
            'NFE_API_TOKEN',
            'NFE_CERT_PATH',
        ];
        $anteriores = [];
        foreach ($chaves as $chave) {
            $anteriores[$chave] = $_ENV[$chave] ?? null;
            putenv($chave);
            unset($_ENV[$chave]);
        }

        try {
            $settings = Settings::fromEnvironment(dirname(__DIR__));
        } finally {
            foreach ($anteriores as $chave => $valor) {
                if ($valor === null) {
                    putenv($chave);
                    unset($_ENV[$chave]);
                } else {
                    putenv($chave . '=' . $valor);
                    $_ENV[$chave] = $valor;
                }
            }
        }

        $this->assertSame(2, $settings->tpAmb);
        $this->assertSame('5102', $settings->cfopVendaMesmaUf);
        $this->assertSame('6102', $settings->cfopVendaOutraUf);
        $this->assertNull($settings->certPath);
        $this->assertFalse($settings->emitente->completo());
    }
}
