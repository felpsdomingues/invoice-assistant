<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

use InvoiceEngine\Config\Settings;
use InvoiceEngine\Fiscal\CfopDecisao;
use InvoiceEngine\Fiscal\Uf;
use InvoiceEngine\Http\ApiException;
use DOMDocument;
use NFePHP\NFe\Make;
use stdClass;

/**
 * Monta a NF-e modelo 55 (layout 4.00 / PL_009_V4) sem falar com a SEFAZ.
 * tpNF=1 é o tipo fiscal da operação de venda no layout; o CFOP não é
 * escolhido como entrada/saída — só pela UF do destinatário (5.xxx / 6.xxx).
 */
final class NFeXmlBuilder
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function build(EmitirPedido $pedido): NFeMontada
    {
        if ($pedido->itens === []) {
            throw new ApiException(422, 'payload_invalido', [
                'mensagem' => 'A NF-e precisa de ao menos um item.',
            ]);
        }

        $emit = $this->settings->emitente;
        $resolver = $this->settings->cfopResolver();
        $itens = [];
        $idDest = null;
        $vProd = 0.0;
        $vDesc = 0.0;
        $vFrete = 0.0;

        foreach ($pedido->itens as $item) {
            $override = $item->cfop ?? $pedido->cfop;
            $origem = $item->cfop !== null ? 'override_item' : ($pedido->cfop !== null ? 'override_pedido' : '');
            $decisao = $resolver->resolve($emit->uf, $pedido->destinatario->endereco->uf, $override, $origem);
            if ($idDest === null) {
                $idDest = $decisao->idDest;
            } elseif ($idDest !== $decisao->idDest) {
                throw new ApiException(422, 'cfop_inconsistente', [
                    'mensagem' => 'Os itens resolveram destinos fiscais diferentes.',
                ]);
            }
            $itens[] = [$item, $decisao];
            $vProd += $item->valorProduto;
            $vDesc += $item->valorDesconto;
            $vFrete += $item->valorFrete;
        }

        $vProd = round($vProd, 2);
        $vDesc = round($vDesc, 2);
        $vFrete = round($vFrete, 2);
        $vNf = round($vProd - $vDesc + $vFrete, 2);
        if ($vNf <= 0) {
            throw new ApiException(422, 'total_invalido', [
                'mensagem' => 'O valor da nota precisa ser maior que zero.',
            ]);
        }

        $make = new Make(Settings::SCHEMES);
        $make->setCheckGtin(false);

        $make->taginfNFe($this->std(['versao' => Settings::LAYOUT]));
        $ide = [
            'cUF' => Uf::codigo($emit->uf),
            'natOp' => $pedido->naturezaOperacao,
            'mod' => (string) Settings::MODELO,
            'serie' => $pedido->serie,
            'nNF' => $pedido->numero,
            'tpNF' => 1,
            'idDest' => $idDest,
            'cMunFG' => $emit->cMun,
            'tpImp' => 1,
            'tpEmis' => 1,
            'tpAmb' => $this->settings->tpAmb,
            'finNFe' => 1,
            'indFinal' => $pedido->indFinal,
            'indPres' => $this->settings->indPres,
            'procEmi' => 0,
            'verProc' => $this->settings->verProc,
        ];
        if (in_array($this->settings->indPres, [2, 3, 4, 9], true)) {
            $ide['indIntermed'] = $this->settings->indIntermed;
        }
        $make->tagide($this->std($ide));

        $make->tagEmit($this->std([
            'CNPJ' => $emit->cnpj,
            'xNome' => $emit->razao,
            'xFant' => $emit->fantasia,
            'IE' => $emit->ie,
            'CRT' => $emit->crt,
        ]));
        $make->tagenderEmit($this->std([
            'xLgr' => $emit->logradouro,
            'nro' => $emit->numero,
            'xCpl' => $emit->complemento,
            'xBairro' => $emit->bairro,
            'cMun' => $emit->cMun,
            'xMun' => $emit->municipio,
            'UF' => $emit->uf,
            'CEP' => $emit->cep,
            'cPais' => '1058',
            'xPais' => 'Brasil',
            'fone' => $emit->fone,
        ]));

        $dest = $pedido->destinatario;
        $tagDest = [
            'xNome' => $this->settings->isProducao() ? $dest->nome : Settings::NOME_HOMOLOGACAO,
            'indIEDest' => $dest->indicadorIe,
            'IE' => $dest->ie,
            'email' => $dest->email,
        ];
        if ($dest->tipoDocumento === 'cnpj') {
            $tagDest['CNPJ'] = $dest->documento;
        } else {
            $tagDest['CPF'] = $dest->documento;
        }
        $make->tagdest($this->std($tagDest));
        $make->tagenderDest($this->std([
            'xLgr' => $dest->endereco->logradouro,
            'nro' => $dest->endereco->numero,
            'xCpl' => $dest->endereco->complemento,
            'xBairro' => $dest->endereco->bairro,
            'cMun' => $dest->endereco->codigoMunicipio,
            'xMun' => $dest->endereco->municipio,
            'UF' => $dest->endereco->uf,
            'CEP' => $dest->endereco->cep,
            'cPais' => '1058',
            'xPais' => 'Brasil',
            'fone' => $dest->endereco->telefone,
        ]));

        $montados = [];
        foreach ($itens as [$item, $decisao]) {
            /** @var ItemPedido $item */
            /** @var CfopDecisao $decisao */
            $make->tagprod($this->std([
                'item' => $item->nItem,
                'cProd' => $item->codigo,
                'cEAN' => $item->gtin,
                'xProd' => $item->descricao,
                'NCM' => $item->ncm,
                'CFOP' => $decisao->cfop,
                'uCom' => $item->unidade,
                'qCom' => $item->quantidade,
                'vUnCom' => $item->valorUnitario,
                'vProd' => $item->valorProduto,
                'cEANTrib' => $item->gtin,
                'uTrib' => $item->unidade,
                'qTrib' => $item->quantidade,
                'vUnTrib' => $item->valorUnitario,
                'vFrete' => $item->valorFrete > 0 ? $item->valorFrete : null,
                'vDesc' => $item->valorDesconto > 0 ? $item->valorDesconto : null,
                'indTot' => 1,
            ]));
            $make->tagimposto($this->std(['item' => $item->nItem]));
            $this->impostoIcms($make, $item);
            $this->pisCofins($make, $item->nItem);
            if ($item->difal !== null) {
                $this->difal($make, $item);
            }
            $montados[] = new ItemMontado($item->nItem, $decisao->cfop, $decisao->origem, $item->valorProduto);
        }

        $make->tagtransp($this->std(['modFrete' => $this->settings->modFrete]));

        $vPag = $pedido->tPag === '90' ? 0.0 : $vNf;
        $make->tagpag($this->std([]));
        $make->tagdetPag($this->std([
            'indPag' => $pedido->indPag,
            'tPag' => $pedido->tPag,
            'xPag' => $pedido->xPag,
            'vPag' => $vPag,
        ]));

        $partes = [];
        if (!$this->settings->isProducao()) {
            $partes[] = 'NF-e emitida em homologacao (tpAmb=2), sem valor fiscal.';
        }
        if ($pedido->infCpl !== null && $pedido->infCpl !== '') {
            $partes[] = $pedido->infCpl;
        }
        if ($partes !== []) {
            $make->taginfAdic($this->std(['infCpl' => mb_substr(implode(' ', $partes), 0, 5000)]));
        }

        if ($this->settings->responsavelTecnicoCompleto()) {
            $make->taginfRespTec($this->std([
                'CNPJ' => $this->settings->respTecCnpj,
                'xContato' => $this->settings->respTecContato,
                'email' => $this->settings->respTecEmail,
                'fone' => $this->settings->respTecFone,
            ]));
        }

        $xml = $make->getXML();
        $erros = $make->getErrors();
        if ($xml === '' || $erros !== []) {
            throw new ApiException(422, 'montagem_nfe', [
                'mensagem' => 'A biblioteca sped-nfe não concluiu a NF-e.',
                'detalhes' => $erros !== [] ? array_values($erros) : ['XML vazio'],
            ]);
        }
        if (!str_contains($xml, '<tpAmb>' . $this->settings->tpAmb . '</tpAmb>') || !str_contains($xml, '<mod>55</mod>')) {
            throw new ApiException(500, 'trava_fase_a', [
                'mensagem' => 'A NF-e saiu do contrato da Fase A (modelo 55, tpAmb configurado).',
            ]);
        }

        $this->assertSchemaSemAssinatura($xml);

        $chave = $make->getChave();
        if (preg_match('/^\d{44}$/', $chave) !== 1) {
            throw new ApiException(422, 'chave_invalida', [
                'mensagem' => 'A chave de acesso não ficou com 44 dígitos.',
                'chave' => $chave,
            ]);
        }

        return new NFeMontada(
            xml: $xml,
            chave: $chave,
            idDest: (int) $idDest,
            itens: $montados,
            vProd: $vProd,
            vDesc: $vDesc,
            vFrete: $vFrete,
            vNf: $vNf,
            nomeInformado: $dest->nome,
            nomeNoXml: $this->settings->isProducao() ? $dest->nome : Settings::NOME_HOMOLOGACAO,
        );
    }

    private function impostoIcms(Make $make, ItemPedido $item): void
    {
        if ($this->settings->simplesNacional()) {
            $dados = [
                'item' => $item->nItem,
                'orig' => $item->origem,
                'CSOSN' => $item->csosn,
            ];
            if ($item->csosn === '101') {
                $base = round($item->valorProduto - $item->valorDesconto, 2);
                $dados['pCredSN'] = $item->pIcms;
                $dados['vCredICMSSN'] = round($base * (float) $item->pIcms / 100, 2);
            }
            $make->tagICMSSN($this->std($dados));

            return;
        }

        $dados = [
            'item' => $item->nItem,
            'orig' => $item->origem,
            'CST' => $item->cst,
        ];
        if ($item->cst === '00') {
            $base = round($item->valorProduto - $item->valorDesconto, 2);
            $dados['modBC'] = 3;
            $dados['vBC'] = $base;
            $dados['pICMS'] = $item->pIcms;
            $dados['vICMS'] = round($base * (float) $item->pIcms / 100, 2);
        }
        $make->tagICMS($this->std($dados));
    }

    private function pisCofins(Make $make, int $nItem): void
    {
        $make->tagPIS($this->std($this->tributoFederal($nItem, $this->settings->pisCst, 'pPIS', 'vPIS')));
        $make->tagCOFINS($this->std($this->tributoFederal($nItem, $this->settings->cofinsCst, 'pCOFINS', 'vCOFINS')));
    }

    /**
     * @return array<string, int|string|float>
     */
    private function tributoFederal(int $nItem, string $cst, string $aliquota, string $valor): array
    {
        $dados = [
            'item' => $nItem,
            'CST' => $cst,
        ];
        if (!in_array($cst, ['04', '05', '06', '07', '08', '09'], true)) {
            $dados['vBC'] = 0;
            $dados[$aliquota] = 0;
            $dados[$valor] = 0;
        }

        return $dados;
    }

    private function difal(Make $make, ItemPedido $item): void
    {
        $difal = $item->difal;
        if ($difal === null) {
            return;
        }
        $base = round($item->valorProduto - $item->valorDesconto, 2);
        $partilha = round($base * ($difal->pIcmsUfDest - $difal->pIcmsInter) / 100, 2);
        if ($partilha < 0) {
            $partilha = 0.0;
        }
        $fcp = round($base * $difal->pFcpUfDest / 100, 2);
        $make->tagICMSUFDest($this->std([
            'item' => $item->nItem,
            'vBCUFDest' => $base,
            'vBCFCPUFDest' => $base,
            'pFCPUFDest' => $difal->pFcpUfDest,
            'pICMSUFDest' => $difal->pIcmsUfDest,
            'pICMSInter' => $difal->pIcmsInter,
            'vFCPUFDest' => $fcp,
            'vICMSUFDest' => $partilha,
            'vICMSUFRemet' => 0,
        ]));
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function std(array $dados): stdClass
    {
        $std = new stdClass();
        foreach ($dados as $chave => $valor) {
            if ($valor === '') {
                $valor = null;
            }
            $std->{$chave} = $valor;
        }

        return $std;
    }

    private function assertSchemaSemAssinatura(string $xml): void
    {
        $anterior = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->loadXML($xml);
        $valido = $dom->schemaValidate($this->xsdPath());
        $erros = [];
        foreach (libxml_get_errors() as $erro) {
            $mensagem = trim($erro->message);
            if (str_contains($mensagem, 'Signature') || str_contains($mensagem, 'xmldsig')) {
                continue;
            }
            $erros[] = $mensagem;
        }
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        if ($valido || $erros === []) {
            return;
        }

        throw new ApiException(422, 'xml_invalido', [
            'mensagem' => 'O XML montado não passou no schema NF-e 4.00 (PL_009_V4). A assinatura entra só com o A1.',
            'detalhes' => $erros,
        ]);
    }

    private function xsdPath(): string
    {
        $path = $this->settings->projectRoot
            . '/vendor/nfephp-org/sped-nfe/schemes/'
            . Settings::SCHEMES
            . '/nfe_v4.00.xsd';
        if (!is_file($path)) {
            throw new ApiException(500, 'xsd_ausente', [
                'mensagem' => 'Schema PL_009_V4 não encontrado. Rode composer install.',
            ]);
        }

        return $path;
    }
}
