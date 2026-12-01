<?php

declare(strict_types=1);

namespace InvoiceEngine\Tests;

use InvoiceEngine\Config\Settings;
use InvoiceEngine\Http\Kernel;
use InvoiceEngine\NFe\CertificateProvider;
use InvoiceEngine\NFe\DanfeRenderer;
use InvoiceEngine\NFe\DocumentStore;
use InvoiceEngine\NFe\EmitirService;
use InvoiceEngine\NFe\NFeXmlBuilder;
use InvoiceEngine\Tests\Support\Fixture;
use InvoiceEngine\Tests\Support\SpyAuthorizer;
use PHPUnit\Framework\TestCase;

final class EmitirHttpTest extends TestCase
{
    public function testHealthNaoVazaSegredo(): void
    {
        $resposta = $this->kernel()->handle('GET', '/health', [], '');

        $this->assertSame(200, $resposta->status);
        $this->assertSame(55, $resposta->body['modelo']);
        $this->assertSame(2, $resposta->body['tp_amb']);
        $this->assertSame('5102', $resposta->body['cfop_venda_mesma_uf']);
        $this->assertSame('6102', $resposta->body['cfop_venda_outra_uf']);
        $this->assertFalse($resposta->body['certificado_caminho_definido']);
        $this->assertFalse($resposta->body['certificado_legivel']);
        $this->assertArrayNotHasKey('cert_path', $resposta->body);
    }

    public function testPostExigeBearer(): void
    {
        $resposta = $this->kernel()->handle('POST', '/nfe/emitir', [], '{}');

        $this->assertSame(401, $resposta->status);
    }

    public function testPayloadInvalido(): void
    {
        $resposta = $this->post(['natureza_operacao' => 'Venda']);

        $this->assertSame(422, $resposta->status);
        $this->assertSame('payload_invalido', $resposta->body['erro']);
    }

    public function testDryRunMesmaUfMontaCfop5102SemSefaz(): void
    {
        $spy = new SpyAuthorizer();
        $resposta = $this->post(Fixture::payload('SP'), $spy);

        $this->assertSame(200, $resposta->status, json_encode($resposta->body, JSON_UNESCAPED_UNICODE) ?: '');
        $this->assertSame('xml_montado', $resposta->body['status']);
        $this->assertSame('5102', $resposta->body['cfop']);
        $this->assertSame(1, $resposta->body['id_dest']);
        $this->assertSame('config_mesma_uf', $resposta->body['itens'][0]['origem_cfop']);
        $this->assertSame(99.8, $resposta->body['totais']['v_nf']);
        $this->assertNull($resposta->body['protocolo']);
        $this->assertFalse($resposta->body['autorizacao']['executada']);
        $this->assertSame(0, $spy->calls);
        $this->assertXmlDeVenda($resposta->body['xml'], '5102', 'SP');
        $this->assertSame('preview', $resposta->body['danfe']['status']);
        $this->assertStringStartsWith('%PDF', base64_decode((string) $resposta->body['danfe']['pdf_base64'], true) ?: '');
    }

    public function testDryRunOutraUfMontaCfop6102(): void
    {
        $spy = new SpyAuthorizer();
        $resposta = $this->post(Fixture::payload('RJ'), $spy);

        $this->assertSame(200, $resposta->status, json_encode($resposta->body, JSON_UNESCAPED_UNICODE) ?: '');
        $this->assertSame('6102', $resposta->body['cfop']);
        $this->assertSame(2, $resposta->body['id_dest']);
        $this->assertSame('config_outra_uf', $resposta->body['itens'][0]['origem_cfop']);
        $this->assertSame(0, $spy->calls);
        $this->assertXmlDeVenda($resposta->body['xml'], '6102', 'RJ');
    }

    public function testOverrideDeItemEPedido(): void
    {
        $payload = Fixture::payload('RJ');
        $payload['itens'][0]['cfop'] = '6108';
        $resposta = $this->post($payload);

        $this->assertSame(200, $resposta->status, json_encode($resposta->body, JSON_UNESCAPED_UNICODE) ?: '');
        $this->assertSame('6108', $resposta->body['cfop']);
        $this->assertSame('override_item', $resposta->body['itens'][0]['origem_cfop']);
    }

    public function testRejeitaCfopDeEntradaEGrupoTrocado(): void
    {
        $entrada = $this->post(Fixture::payload('SP', '1102'));
        $this->assertSame(422, $entrada->status);
        $this->assertSame('cfop_invalido', $entrada->body['erro']);

        $trocado = $this->post(Fixture::payload('RJ', '5102'));
        $this->assertSame(422, $trocado->status);
        $this->assertSame('cfop_incompativel_com_uf', $trocado->body['erro']);
    }

    public function testDefaultsCustomizadosEntramNoXml(): void
    {
        $settings = Fixture::settings('5101', '6101');
        $resposta = $this->post(Fixture::payload('SP'), settings: $settings);

        $this->assertSame(200, $resposta->status, json_encode($resposta->body, JSON_UNESCAPED_UNICODE) ?: '');
        $this->assertSame('5101', $resposta->body['cfop']);
        $this->assertStringContainsString('<CFOP>5101</CFOP>', $resposta->body['xml']);
    }

    public function testCertificadoConfiguradoMasAusenteNaoChamaSefaz(): void
    {
        $spy = new SpyAuthorizer();
        $settings = Fixture::settings(certPath: '/tmp/invoice-engine-certificado-que-nao-existe.pfx');
        $resposta = $this->post(Fixture::payload('SP'), $spy, $settings);

        $this->assertSame(409, $resposta->status);
        $this->assertSame('certificado_indisponivel', $resposta->body['status']);
        $this->assertSame('5102', $resposta->body['cfop']);
        $this->assertSame(0, $spy->calls);
        $this->assertStringNotContainsString('/tmp/invoice-engine-certificado-que-nao-existe.pfx', json_encode($resposta->body) ?: '');
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function post(
        array $payload,
        ?SpyAuthorizer $spy = null,
        ?Settings $settings = null,
    ): \InvoiceEngine\Http\HttpResponse {
        $json = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->kernel($spy, $settings)->handle(
            'POST',
            '/nfe/emitir',
            ['Authorization' => 'Bearer token-de-teste'],
            $json,
        );
    }

    private function kernel(?SpyAuthorizer $spy = null, ?Settings $settings = null): Kernel
    {
        $settings ??= Fixture::settings();
        $spy ??= new SpyAuthorizer();
        $certificates = new CertificateProvider($settings->certPath, $settings->certPass);
        $service = new EmitirService(
            $settings,
            new NFeXmlBuilder($settings),
            $certificates,
            $spy,
            new DanfeRenderer(),
            new DocumentStore($settings->storageDir, $settings->projectRoot),
        );

        return new Kernel($settings, $service, $certificates);
    }

    private function assertXmlDeVenda(string $xml, string $cfop, string $ufDestino): void
    {
        $this->assertStringContainsString('<mod>55</mod>', $xml);
        $this->assertStringContainsString('<tpAmb>2</tpAmb>', $xml);
        $this->assertStringContainsString('<tpNF>1</tpNF>', $xml);
        $this->assertStringContainsString('<CFOP>' . $cfop . '</CFOP>', $xml);
        $this->assertStringContainsString('<UF>' . $ufDestino . '</UF>', $xml);
        $this->assertStringContainsString(Settings::NOME_HOMOLOGACAO, $xml);
        $this->assertStringNotContainsString('Cliente Exemplo', $xml);
        $this->assertDoesNotMatchRegularExpression('/<CFOP>[1237]/', $xml);
        $this->assertMatchesRegularExpression('/\d{44}/', $xml);
    }
}
