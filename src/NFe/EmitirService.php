<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

use InvoiceEngine\Config\Settings;
use Throwable;

final class EmitirService
{
    public function __construct(
        private readonly Settings $settings,
        private readonly NFeXmlBuilder $builder,
        private readonly CertificateProvider $certificates,
        private readonly NFeAuthorizer $authorizer,
        private readonly DanfeRenderer $danfe,
        private readonly DocumentStore $store,
        private readonly ?NumeroSequencer $sequencer = null,
    ) {
    }

    /** cStat que indicam número já usado/inutilizado na SEFAZ: pula para o próximo. */
    private const CSTAT_NUMERO_OCUPADO = ['539', '206'];

    private const MAX_TENTATIVAS_AUTO = 5;

    public function emitir(EmitirPedido $pedido): EmitirResultado
    {
        $tpAmb = $this->settings->tpAmb;
        if ($pedido->numero > 0 || $this->sequencer === null) {
            if ($pedido->numero <= 0) {
                return new EmitirResultado(422, [
                    'erro' => 'payload_invalido',
                    'mensagem' => 'numero é obrigatório (contador automático indisponível).',
                ]);
            }
            $this->sequencer?->registrarManual($pedido->serie, $tpAmb, $pedido->numero);
            $r = $this->emitirNumero($pedido);

            return new EmitirResultado($r->httpStatus, $r->body + ['numero_automatico' => false]);
        }

        $tentativas = [];
        $r = null;
        for ($i = 0; $i < self::MAX_TENTATIVAS_AUTO; $i++) {
            $numero = $this->sequencer->alocar($pedido->serie, $tpAmb);
            try {
                $r = $this->emitirNumero($pedido->withNumero($numero));
            } catch (Throwable $e) {
                $this->sequencer->liberar($pedido->serie, $tpAmb, $numero);
                throw $e;
            }
            $status = (string) ($r->body['status'] ?? '');
            $cStat = isset($r->body['c_stat']) ? (string) $r->body['c_stat'] : null;
            $tentativas[] = ['numero' => $numero, 'status' => $status, 'c_stat' => $cStat];
            if ($status === 'rejeitada' && in_array($cStat, self::CSTAT_NUMERO_OCUPADO, true)) {
                continue; // número ocupado (Bling/inutilizado): mantém consumido e tenta o próximo
            }
            $naoEnviada = $status === 'falha_sefaz' && ($r->body['enviada_sefaz'] ?? true) === false;
            if ($naoEnviada || in_array($status, ['rejeitada', 'xml_montado', 'certificado_indisponivel'], true) || $r->httpStatus === 503) {
                // não usado na SEFAZ: devolve o número se ainda for o último
                $this->sequencer->liberar($pedido->serie, $tpAmb, $numero);
            }
            // falha_sefaz (timeout/rede): mantém consumido — status incerto, consultar antes de reusar
            break;
        }

        return new EmitirResultado($r->httpStatus, $r->body + [
            'numero_automatico' => true,
            'tentativas_numero' => $tentativas,
        ]);
    }

    private function emitirNumero(EmitirPedido $pedido): EmitirResultado
    {
        if (!$this->settings->emitente->completo()) {
            return new EmitirResultado(503, [
                'erro' => 'emitente_incompleto',
                'mensagem' => 'Preencha o emitente Retail Co no ambiente. O repositório não traz CNPJ real.',
                'campos' => $this->settings->emitente->camposAusentes(),
            ]);
        }

        $montada = $this->builder->build($pedido);
        $xmlPath = $this->store->save('xml', $montada->chave . '.xml', $montada->xml);
        $corpo = $this->corpoBase($pedido, $montada, $xmlPath);

        if (!$this->certificates->isConfigured()) {
            $preview = $this->tentarDanfe($montada->xml, $montada->chave, 'preview');
            $corpo['status'] = 'xml_montado';
            if (isset($preview['arquivo'])) {
                $corpo['arquivos']['pdf'] = $preview['arquivo'];
            }
            $corpo['protocolo'] = null;
            $corpo['c_stat'] = null;
            $corpo['x_motivo'] = null;
            $corpo['danfe'] = $preview;
            $corpo['autorizacao'] = [
                'executada' => false,
                'motivo' => 'NFE_CERT_PATH não configurado. XML montado em dry-run; '
                    . 'a autorização SEFAZ homologação exige o certificado A1 '
                    . '(item 1Password) em NFE_CERT_PATH e NFE_CERT_PASS.',
            ];

            return new EmitirResultado(200, $corpo);
        }

        if (!$this->certificates->isReadable()) {
            $corpo['status'] = 'certificado_indisponivel';
            $corpo['protocolo'] = null;
            $corpo['c_stat'] = null;
            $corpo['x_motivo'] = null;
            $corpo['danfe'] = [
                'status' => 'nao_gerado',
                'aviso' => 'DANFE oficial só sai do XML autorizado. O certificado configurado não está legível.',
            ];
            $corpo['autorizacao'] = [
                'executada' => false,
                'motivo' => 'NFE_CERT_PATH está definido, mas o arquivo não pode ser lido. '
                    . 'Nenhum caminho de certificado é inventado pelo scaffold.',
            ];

            return new EmitirResultado(409, $corpo);
        }

        try {
            $autorizacao = $this->authorizer->authorize($montada->xml);
        } catch (Throwable $e) {
            $corpo['status'] = 'falha_sefaz';
            $corpo['enviada_sefaz'] = $e->getCode() !== 1;
            $corpo['protocolo'] = null;
            $corpo['c_stat'] = null;
            $corpo['x_motivo'] = $e->getMessage();
            $corpo['danfe'] = [
                'status' => 'nao_gerado',
                'aviso' => 'Sem protocolo, o DANFE oficial não foi gerado. O XML montado foi gravado.',
            ];
            $corpo['autorizacao'] = [
                'executada' => true,
                'motivo' => 'Falha ao assinar ou ao contatar a SEFAZ (' . $this->settings->ambienteLabel() . ').',
            ];

            // 424 (não 502): o Cloudflare troca o corpo de 502 da origem pela página dele
            return new EmitirResultado(424, $corpo);
        }

        if (!$autorizacao->authorized || $autorizacao->xmlProc === null) {
            $corpo['status'] = 'rejeitada';
            $corpo['protocolo'] = $autorizacao->protocolo;
            $corpo['c_stat'] = $autorizacao->cStat;
            $corpo['x_motivo'] = $autorizacao->xMotivo;
            $corpo['danfe'] = [
                'status' => 'nao_gerado',
                'aviso' => 'A SEFAZ não autorizou. DANFE oficial não foi gerado.',
            ];
            $corpo['autorizacao'] = [
                'executada' => true,
                'motivo' => $autorizacao->xMotivo ?? 'NF-e não autorizada.',
            ];

            return new EmitirResultado(422, $corpo);
        }

        $xmlPath = $this->store->save('xml', $montada->chave . '.xml', $autorizacao->xmlProc);
        $pdf = $this->tentarDanfe($autorizacao->xmlProc, $montada->chave, 'oficial');
        $corpo['status'] = 'autorizada';
        if (isset($pdf['arquivo'])) {
            $corpo['arquivos']['pdf'] = $pdf['arquivo'];
        }
        $corpo['xml'] = $autorizacao->xmlProc;
        $corpo['arquivos']['xml'] = $xmlPath;
        $corpo['protocolo'] = $autorizacao->protocolo;
        $corpo['c_stat'] = $autorizacao->cStat;
        $corpo['x_motivo'] = $autorizacao->xMotivo;
        $corpo['danfe'] = $pdf;
        $corpo['autorizacao'] = [
            'executada' => true,
            'motivo' => $this->settings->isProducao() ? 'Autorizada em produção (tpAmb=1).' : 'Autorizada em homologação (tpAmb=2).',
        ];

        return new EmitirResultado(200, $corpo);
    }

    /**
     * @return array<string, mixed>
     */
    private function corpoBase(EmitirPedido $pedido, NFeMontada $montada, string $xmlPath): array
    {
        $cfops = array_values(array_unique(array_map(
            static fn (ItemMontado $item): string => $item->cfop,
            $montada->itens,
        )));

        return [
            'fase' => 'A',
            'modelo' => Settings::MODELO,
            'ambiente' => $this->settings->ambienteLabel(),
            'tp_amb' => $this->settings->tpAmb,
            'layout' => Settings::LAYOUT,
            'schemes' => Settings::SCHEMES,
            'chave' => $montada->chave,
            'serie' => $pedido->serie,
            'numero' => $pedido->numero,
            'id_dest' => $montada->idDest,
            'uf_emitente' => $this->settings->emitente->uf,
            'uf_destinatario' => $pedido->destinatario->endereco->uf,
            'cfop' => count($cfops) === 1 ? $cfops[0] : null,
            'itens' => array_map(static fn (ItemMontado $item): array => $item->toArray(), $montada->itens),
            'totais' => [
                'v_prod' => $montada->vProd,
                'v_desc' => $montada->vDesc,
                'v_frete' => $montada->vFrete,
                'v_nf' => $montada->vNf,
            ],
            'destinatario' => [
                'nome_informado' => $montada->nomeInformado,
                'nome_no_xml' => $montada->nomeNoXml,
            ],
            'xml' => $montada->xml,
            'arquivos' => [
                'xml' => $xmlPath,
                'pdf' => null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tentarDanfe(string $xml, string $chave, string $tipo): array
    {
        try {
            $pdf = $this->danfe->render($xml);
        } catch (Throwable $e) {
            return [
                'status' => 'indisponivel',
                'tipo' => $tipo,
                'aviso' => 'sped-da não gerou o PDF: ' . $e->getMessage(),
            ];
        }

        $nome = $tipo === 'oficial' ? $chave . '.pdf' : $chave . '-preview.pdf';
        $path = $this->store->save('pdf', $nome, $pdf);

        return [
            'status' => $tipo === 'oficial' ? 'oficial' : 'preview',
            'tipo' => $tipo,
            'aviso' => $tipo === 'oficial'
                ? 'DANFE do XML autorizado (nfeProc).'
                : 'PDF de prévia do XML ainda não autorizado. Sem valor fiscal.',
            'arquivo' => $path,
            'pdf_base64' => base64_encode($pdf),
        ];
    }
}
