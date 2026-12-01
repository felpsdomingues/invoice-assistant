<?php

declare(strict_types=1);

namespace InvoiceEngine\Http;

use InvoiceEngine\Config\Settings;
use InvoiceEngine\NFe\CertificateProvider;
use InvoiceEngine\NFe\EmitirService;
use InvoiceEngine\NFe\EmitirValidator;
use InvoiceEngine\NFe\NumeroSequencer;
use JsonException;

final class Kernel
{
    public function __construct(
        private readonly Settings $settings,
        private readonly EmitirService $service,
        private readonly CertificateProvider $certificates,
        private readonly ?NumeroSequencer $sequencer = null,
    ) {
    }

    /**
     * @param array<string, string> $headers
     */
    public function handle(string $method, string $path, array $headers, string $body): HttpResponse
    {
        $uri = $path;
        $path = '/' . trim(parse_url($path, PHP_URL_PATH) ?: '/', '/');
        if ($path === '/') {
            $path = '/';
        }

        try {
            $method = strtoupper($method);
            if ($method === 'GET' && $path === '/') {
                return $this->raiz();
            }
            if ($method === 'GET' && $path === '/health') {
                return $this->health();
            }
            if ($method === 'GET' && $path === '/nfe/proximo') {
                return $this->proximo($headers, $uri);
            }
            if ($method === 'POST' && $path === '/nfe/emitir') {
                return $this->emitir($headers, $body);
            }

            return new HttpResponse(404, [
                'erro' => 'nao_encontrado',
                'mensagem' => 'Rota não existe.',
            ]);
        } catch (ApiException $e) {
            return new HttpResponse($e->status, $e->toArray());
        } catch (\Throwable $e) {
            fwrite(STDERR, $e::class . ': ' . $this->redact($e->getMessage()) . "\n");

            return new HttpResponse(500, [
                'erro' => 'falha_interna',
                'mensagem' => $this->redact($e->getMessage()),
            ]);
        }
    }

    private function raiz(): HttpResponse
    {
        return new HttpResponse(200, [
            'servico' => 'invoice-engine',
            'fase' => 'A',
            'health' => '/health',
            'emitir' => 'POST /nfe/emitir',
            'proximo' => 'GET /nfe/proximo?serie=N',
        ]);
    }

    private function health(): HttpResponse
    {
        return new HttpResponse(200, [
            'status' => 'ok',
            'servico' => 'invoice-engine',
            'fase' => 'A',
            'modelo' => Settings::MODELO,
            'tp_amb' => $this->settings->tpAmb,
            'ambiente' => $this->settings->ambienteLabel(),
            'layout' => Settings::LAYOUT,
            'schemes' => Settings::SCHEMES,
            'emitente_configurado' => $this->settings->emitente->completo(),
            'uf_emitente' => $this->settings->emitente->uf !== '' ? $this->settings->emitente->uf : null,
            'cfop_venda_mesma_uf' => $this->settings->cfopVendaMesmaUf,
            'cfop_venda_outra_uf' => $this->settings->cfopVendaOutraUf,
            'certificado_caminho_definido' => $this->certificates->isConfigured(),
            'certificado_legivel' => $this->certificates->isReadable(),
            'danfe' => 'sped-da',
            'serie_padrao' => $this->settings->seriePadrao,
            'numeracao_automatica' => $this->sequencer !== null,
        ]);
    }

    /**
     * @param array<string, string> $headers
     */
    private function proximo(array $headers, string $uri): HttpResponse
    {
        $this->autenticar($headers);
        if ($this->sequencer === null) {
            throw new ApiException(503, 'contador_indisponivel', ['mensagem' => 'Contador nNF não configurado.']);
        }
        parse_str((string) (parse_url($uri, PHP_URL_QUERY) ?? ''), $q);
        $serie = isset($q['serie']) && preg_match('/^\d{1,3}$/', (string) $q['serie']) === 1
            ? (int) $q['serie']
            : $this->settings->seriePadrao;
        $tpAmb = $this->settings->tpAmb;

        return new HttpResponse(200, [
            'serie' => $serie,
            'tp_amb' => $tpAmb,
            'ultimo' => $this->sequencer->ultimo($serie, $tpAmb),
            'proximo' => $this->sequencer->proximo($serie, $tpAmb),
            'consome' => false,
        ]);
    }

    /**
     * @param array<string, string> $headers
     */
    private function autenticar(array $headers): void
    {
        if ($this->settings->apiToken === '') {
            throw new ApiException(503, 'token_ausente', [
                'mensagem' => 'Defina NFE_API_TOKEN antes de emitir.',
            ]);
        }
        $token = $this->bearer($headers);
        if ($token === null || !hash_equals($this->settings->apiToken, $token)) {
            throw new ApiException(401, 'nao_autorizado', [
                'mensagem' => 'Credencial ausente ou inválida.',
            ]);
        }
    }

    /**
     * @param array<string, string> $headers
     */
    private function emitir(array $headers, string $body): HttpResponse
    {
        if ($this->settings->apiToken === '') {
            throw new ApiException(503, 'token_ausente', [
                'mensagem' => 'Defina NFE_API_TOKEN antes de emitir.',
            ]);
        }
        $token = $this->bearer($headers);
        if ($token === null || !hash_equals($this->settings->apiToken, $token)) {
            throw new ApiException(401, 'nao_autorizado', [
                'mensagem' => 'Credencial ausente ou inválida.',
            ]);
        }
        if (trim($body) === '') {
            throw new ApiException(400, 'json_invalido', [
                'mensagem' => 'Envie um JSON no corpo do POST.',
            ]);
        }

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ApiException(400, 'json_invalido', [
                'mensagem' => 'O corpo não é um JSON válido.',
            ]);
        }
        if (!is_array($data) || array_is_list($data)) {
            throw new ApiException(400, 'json_invalido', [
                'mensagem' => 'O JSON precisa ser um objeto.',
            ]);
        }

        $pedido = (new EmitirValidator($this->settings))->validate($data);
        $resultado = $this->service->emitir($pedido);

        return new HttpResponse($resultado->httpStatus, $resultado->body);
    }

    /**
     * @param array<string, string> $headers
     */
    private function bearer(array $headers): ?string
    {
        $auth = null;
        foreach ($headers as $nome => $valor) {
            if (strcasecmp((string) $nome, 'Authorization') === 0) {
                $auth = (string) $valor;
                break;
            }
        }
        if ($auth === null || preg_match('/^Bearer\s+(\S+)$/i', trim($auth), $m) !== 1) {
            return null;
        }

        return $m[1];
    }

    private function redact(string $mensagem): string
    {
        $senha = (string) $this->settings->certPass;
        if ($senha !== '' && str_contains($mensagem, $senha)) {
            return str_replace($senha, '***', $mensagem);
        }

        return $mensagem;
    }
}
