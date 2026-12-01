<?php

declare(strict_types=1);

namespace InvoiceEngine\Tests;

use PHPUnit\Framework\TestCase;

final class RepoGuardTest extends TestCase
{
    public function testEnvExampleCobreOContratoSemSegredo(): void
    {
        $texto = (string) file_get_contents(dirname(__DIR__) . '/.env.example');
        $obrigatorias = [
            'NFE_API_TOKEN=',
            'NFE_TP_AMB=2',
            'NFE_EMIT_CNPJ=',
            'NFE_EMIT_IE=',
            'NFE_EMIT_UF=',
            'NFE_CFOP_VENDA_MESMA_UF=5102',
            'NFE_CFOP_VENDA_OUTRA_UF=6102',
            'NFE_CERT_PATH=',
            'NFE_CERT_PASS=',
        ];
        foreach ($obrigatorias as $linha) {
            $this->assertStringContainsString($linha, $texto);
        }
        $this->assertDoesNotMatchRegularExpression('/^NFE_API_TOKEN=.+/m', $texto);
        $this->assertDoesNotMatchRegularExpression('/^NFE_CERT_PASS=.+/m', $texto);
        $this->assertDoesNotMatchRegularExpression('/^NFE_CERT_PATH=.+/m', $texto);
        $this->assertDoesNotMatchRegularExpression('/^NFE_EMIT_CNPJ=.+/m', $texto);
    }

    public function testSrcNaoEmbuteCertificadoNemPath(): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__) . '/src'));
        $texto = '';
        foreach ($iterator as $arquivo) {
            if ($arquivo->isFile() && $arquivo->getExtension() === 'php') {
                $texto .= (string) file_get_contents($arquivo->getPathname());
            }
        }

        $this->assertStringNotContainsString('BEGIN CERTIFICATE', $texto);
        $this->assertDoesNotMatchRegularExpression('/[\'"][^\'"]+\.pfx[\'"]/', $texto);
        $this->assertStringContainsString('NFE_CERT_PATH', $texto);
        $this->assertStringContainsString('NFE_CERT_PASS', $texto);
    }
}
