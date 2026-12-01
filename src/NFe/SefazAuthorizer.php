<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

use InvoiceEngine\Config\Settings;
use DOMDocument;
use DOMElement;
use NFePHP\NFe\Complements;
use NFePHP\NFe\Tools;
use RuntimeException;
use Throwable;

/**
 * Assina com o A1 e envia o lote síncrono à SEFAZ de homologação (tpAmb=2).
 * Só é chamado quando NFE_CERT_PATH aponta para um arquivo legível.
 */
final class SefazAuthorizer implements NFeAuthorizer
{
    private const AUTORIZADA = ['100', '150', '120'];

    public function __construct(
        private readonly Settings $settings,
        private readonly CertificateProvider $certificates,
    ) {
    }

    public function authorize(string $xml): AuthorizationResult
    {
        $enviado = false;
        try {
            $tools = new Tools($this->configJson(), $this->certificates->load());
            $tools->model(Settings::MODELO);
            $assinada = $tools->signNFe($xml);
            $idLote = str_pad((string) random_int(1, 999999999999999), 15, '0', STR_PAD_LEFT);
            $enviado = true;
            $resposta = $tools->sefazEnviaLote([$assinada], $idLote, 1);
            $lido = $this->ler($resposta);
            if ($lido['cStatLote'] === '103' && $lido['nRec'] !== null) {
                $resposta = $this->aguardarRecibo($tools, $lido['nRec']);
                $lido = $this->ler($resposta);
            }
        } catch (Throwable $e) {
            // code 1 = falhou antes de enviar à SEFAZ (número livre); 2 = durante/após envio (status incerto)
            throw new RuntimeException($this->semSegredo($e->getMessage()), $enviado ? 2 : 1, $e);
        }

        $autorizada = in_array((string) $lido['cStat'], self::AUTORIZADA, true);
        $xmlProc = null;
        if ($autorizada) {
            $xmlProc = Complements::toAuthorize($assinada, $resposta);
        }

        return new AuthorizationResult(
            authorized: $autorizada && $xmlProc !== null,
            protocolo: $lido['nProt'],
            cStat: $lido['cStat'] ?? $lido['cStatLote'],
            xMotivo: $lido['xMotivo'],
            xmlProc: $xmlProc,
            chave: $lido['chNFe'],
            rawResponse: $resposta,
        );
    }

    private function aguardarRecibo(Tools $tools, string $recibo): string
    {
        $ultimo = '';
        for ($tentativa = 0; $tentativa < 3; $tentativa++) {
            sleep(2);
            $ultimo = $tools->sefazConsultaRecibo($recibo, $this->settings->tpAmb);
            $lido = $this->ler($ultimo);
            if ($lido['cStat'] !== null) {
                return $ultimo;
            }
        }

        return $ultimo;
    }

    /**
     * @return array{cStatLote: ?string, cStat: ?string, xMotivo: ?string, nProt: ?string, chNFe: ?string, nRec: ?string}
     */
    private function ler(string $xml): array
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        if ($xml === '' || !$dom->loadXML($xml)) {
            return [
                'cStatLote' => null,
                'cStat' => null,
                'xMotivo' => 'Resposta SEFAZ vazia ou ilegível.',
                'nProt' => null,
                'chNFe' => null,
                'nRec' => null,
            ];
        }

        $raiz = $dom->getElementsByTagName('retEnviNFe')->item(0)
            ?? $dom->getElementsByTagName('retConsReciNFe')->item(0);
        $infProt = $dom->getElementsByTagName('infProt')->item(0);

        return [
            'cStatLote' => $raiz instanceof DOMElement ? $this->filho($raiz, 'cStat') : null,
            'cStat' => $infProt instanceof DOMElement ? $this->filho($infProt, 'cStat') : null,
            'xMotivo' => $infProt instanceof DOMElement
                ? $this->filho($infProt, 'xMotivo')
                : ($raiz instanceof DOMElement ? $this->filho($raiz, 'xMotivo') : null),
            'nProt' => $infProt instanceof DOMElement ? $this->filho($infProt, 'nProt') : null,
            'chNFe' => $infProt instanceof DOMElement ? $this->filho($infProt, 'chNFe') : null,
            'nRec' => $dom->getElementsByTagName('nRec')->item(0)?->textContent,
        ];
    }

    private function filho(DOMElement $pai, string $nome): ?string
    {
        foreach ($pai->childNodes as $filho) {
            if ($filho instanceof DOMElement && $filho->localName === $nome) {
                $texto = trim($filho->textContent);

                return $texto === '' ? null : $texto;
            }
        }

        return null;
    }

    private function configJson(): string
    {
        $emit = $this->settings->emitente;
        $json = json_encode([
            'atualizacao' => (new \DateTimeImmutable('now', new \DateTimeZone('America/Sao_Paulo')))->format('Y-m-d H:i:s'),
            'tpAmb' => $this->settings->tpAmb,
            'razaosocial' => $emit->razao,
            'cnpj' => $emit->cnpj,
            'siglaUF' => $emit->uf,
            'schemes' => Settings::SCHEMES,
            'versao' => Settings::LAYOUT,
            'tokenIBPT' => '',
            'CSC' => '',
            'CSCid' => '',
        ], JSON_THROW_ON_ERROR);

        return $json;
    }

    private function semSegredo(string $mensagem): string
    {
        $senha = (string) $this->settings->certPass;
        if ($senha !== '' && str_contains($mensagem, $senha)) {
            $mensagem = str_replace($senha, '***', $mensagem);
        }

        return $mensagem;
    }
}
