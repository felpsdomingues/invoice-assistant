<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

use InvoiceEngine\Config\Settings;
use InvoiceEngine\Fiscal\Documento;
use InvoiceEngine\Fiscal\Uf;
use InvoiceEngine\Http\ApiException;

final class EmitirValidator
{
    /** @var list<string> */
    private array $erros = [];

    /** @var list<string> */
    private const TPAG = [
        '01', '02', '03', '04', '05', '10', '11', '12', '13', '14', '15',
        '16', '17', '18', '19', '90', '99',
    ];

    /** @var list<string> */
    private const CSOSN_SUPORTADOS = ['101', '102', '103', '300', '400'];

    /** @var list<string> */
    private const CST_SUPORTADOS = ['00', '40', '41', '50'];

    public function __construct(private readonly Settings $settings)
    {
    }

    /**
     * @param array<mixed> $body
     */
    public function validate(array $body): EmitirPedido
    {
        $this->erros = [];

        $natureza = $this->texto($body, 'natureza_operacao', 1, 60, true);
        $serie = array_key_exists('serie', $body)
            ? $this->inteiro($body['serie'], 'serie', 0, 999)
            : $this->settings->seriePadrao;
        $numeroRaw = $body['numero'] ?? null;
        // numero ausente/0 => alocação automática pelo contador (0 = auto)
        $numero = ($numeroRaw === null || $numeroRaw === '' || $numeroRaw === '0' || (is_int($numeroRaw) && $numeroRaw <= 0))
            ? 0
            : $this->inteiro($numeroRaw, 'numero', 1, 999999999);
        $indFinal = array_key_exists('consumidor_final', $body)
            ? ($this->bool($body['consumidor_final'], 'consumidor_final') ? 1 : 0)
            : $this->settings->indFinal;

        $dest = $this->destinatario(is_array($body['destinatario'] ?? null) ? $body['destinatario'] : null);
        $cfopPedido = $this->cfopOpcional($body['cfop'] ?? null, 'cfop');
        $difalPedido = $this->difal(is_array($body['difal'] ?? null) ? $body['difal'] : null, 'difal');
        $itens = $this->itens(is_array($body['itens'] ?? null) ? $body['itens'] : null, $difalPedido);
        $pagamento = $this->pagamento(is_array($body['pagamento'] ?? null) ? $body['pagamento'] : null);
        $infCpl = $this->textoOpcional($body['informacoes_complementares'] ?? null, 'informacoes_complementares', 5000);

        if ($itens !== null) {
            $frete = 0.0;
            $liquido = 0.0;
            foreach ($itens as $item) {
                $frete += $item->valorFrete;
                $liquido += $item->valorProduto - $item->valorDesconto + $item->valorFrete;
            }
            if (round($frete, 2) > 0.0 && $this->settings->modFrete === 9) {
                $this->erros[] = 'Há valor_frete no item, mas NFE_MOD_FRETE=9 (sem transporte).';
            }
            if (isset($body['totais']) && is_array($body['totais']) && array_key_exists('v_nf', $body['totais'])) {
                $informado = $this->decimal($body['totais']['v_nf'], 'totais.v_nf', 2);
                $esperado = round($liquido, 2);
                if ($informado !== null && abs($informado - $esperado) > 0.009) {
                    $this->erros[] = 'totais.v_nf (' . number_format($informado, 2, '.', '')
                        . ') difere do calculado (' . number_format($esperado, 2, '.', '') . ').';
                }
            }
        }

        if ($dest !== null && $this->settings->emitente->uf !== '') {
            $interestadual = $dest->endereco->uf !== $this->settings->emitente->uf;
            $naoContribuinte = in_array($dest->indicadorIe, [2, 9], true);
            if (!$interestadual && ($difalPedido !== null || $this->itemTemDifal($itens))) {
                $this->erros[] = 'difal só entra quando a UF do destinatário é diferente da UF do emitente.';
            }
            if ($interestadual && $indFinal === 1 && $naoContribuinte && !$this->settings->simplesNacional()) {
                foreach ($itens ?? [] as $item) {
                    if ($item->difal === null) {
                        $this->erros[] = 'Item ' . $item->nItem
                            . ': operação interestadual para consumidor final não contribuinte no regime normal '
                            . 'exige difal (p_icms_uf_dest, p_icms_inter, p_fcp_uf_dest).';
                    }
                }
            }
        }

        if ($this->erros !== []) {
            throw new ApiException(422, 'payload_invalido', [
                'mensagem' => 'O pedido não passou na validação.',
                'detalhes' => $this->erros,
            ]);
        }

        if ($dest === null || $itens === null || $pagamento === null || $natureza === null || $numero === null || $serie === null) {
            throw new ApiException(422, 'payload_invalido', [
                'mensagem' => 'O pedido não passou na validação.',
                'detalhes' => ['payload incompleto'],
            ]);
        }

        return new EmitirPedido(
            naturezaOperacao: $natureza,
            serie: $serie,
            numero: $numero,
            destinatario: $dest,
            itens: $itens,
            cfop: $cfopPedido,
            tPag: $pagamento['t_pag'],
            xPag: $pagamento['x_pag'],
            indPag: $pagamento['ind_pag'],
            infCpl: $infCpl,
            indFinal: $indFinal,
            difal: $difalPedido,
        );
    }

    /**
     * @param array<mixed>|null $raw
     */
    private function destinatario(?array $raw): ?Destinatario
    {
        if ($raw === null) {
            $this->erros[] = 'destinatario é obrigatório.';

            return null;
        }

        $documento = Documento::digitos($this->string($raw['documento'] ?? null));
        $tipo = Documento::tipo($documento);
        if ($tipo === null) {
            $this->erros[] = 'destinatario.documento deve ser um CPF ou CNPJ válido.';
        }
        $nome = $this->limite($this->string($raw['nome'] ?? null), 'destinatario.nome', 2, 60);
        $indicador = $this->inteiro($raw['indicador_ie'] ?? null, 'destinatario.indicador_ie', 1, 9);
        if ($indicador !== null && !in_array($indicador, [1, 2, 9], true)) {
            $this->erros[] = 'destinatario.indicador_ie deve ser 1 (contribuinte), 2 (isento) ou 9 (não contribuinte).';
            $indicador = null;
        }
        $ie = $this->textoOpcional($raw['ie'] ?? null, 'destinatario.ie', 14);
        if ($indicador === 1 && ($ie === null || $ie === '')) {
            $this->erros[] = 'destinatario.ie é obrigatória quando indicador_ie=1.';
        }
        if ($indicador !== null && $indicador !== 1 && $ie !== null) {
            $this->erros[] = 'destinatario.ie só deve ser enviada quando indicador_ie=1.';
        }
        $email = $this->textoOpcional($raw['email'] ?? null, 'destinatario.email', 60);
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->erros[] = 'destinatario.email inválido.';
        }

        $enderecoRaw = is_array($raw['endereco'] ?? null) ? $raw['endereco'] : null;
        $endereco = $this->endereco($enderecoRaw);
        if ($nome === null || $indicador === null || $endereco === null || $tipo === null) {
            return null;
        }

        return new Destinatario(
            documento: $documento,
            tipoDocumento: $tipo,
            nome: $nome,
            indicadorIe: $indicador,
            ie: $indicador === 1 ? Documento::digitos((string) $ie) : null,
            email: $email,
            endereco: $endereco,
        );
    }

    /**
     * @param array<mixed>|null $raw
     */
    private function endereco(?array $raw): ?Endereco
    {
        if ($raw === null) {
            $this->erros[] = 'destinatario.endereco é obrigatório.';

            return null;
        }

        $uf = strtoupper(trim($this->string($raw['uf'] ?? null)));
        if (!isset(Uf::CODES[$uf])) {
            $this->erros[] = 'destinatario.endereco.uf inválida.';
            $uf = '';
        }
        $cMun = Documento::digitos($this->string($raw['codigo_municipio'] ?? null));
        if (preg_match('/^\d{7}$/', $cMun) !== 1) {
            $this->erros[] = 'destinatario.endereco.codigo_municipio deve ter 7 dígitos (IBGE).';
        } elseif ($uf !== '' && !Uf::municipioCombina($cMun, $uf)) {
            $this->erros[] = 'destinatario.endereco.codigo_municipio não pertence à UF informada.';
        }
        $cep = Documento::digitos($this->string($raw['cep'] ?? null));
        if (preg_match('/^\d{8}$/', $cep) !== 1) {
            $this->erros[] = 'destinatario.endereco.cep deve ter 8 dígitos.';
        }
        $logradouro = $this->limite($this->string($raw['logradouro'] ?? null), 'destinatario.endereco.logradouro', 2, 60);
        $numero = $this->limite($this->string($raw['numero'] ?? null), 'destinatario.endereco.numero', 1, 60);
        $bairro = $this->limite($this->string($raw['bairro'] ?? null), 'destinatario.endereco.bairro', 2, 60);
        $municipio = $this->limite($this->string($raw['municipio'] ?? null), 'destinatario.endereco.municipio', 2, 60);
        $complemento = $this->textoOpcional($raw['complemento'] ?? null, 'destinatario.endereco.complemento', 60);
        $telefone = $this->textoOpcional($raw['telefone'] ?? null, 'destinatario.endereco.telefone', 14);
        if ($telefone !== null) {
            $telefone = Documento::digitos($telefone);
            if (strlen($telefone) < 6 || strlen($telefone) > 14) {
                $this->erros[] = 'destinatario.endereco.telefone deve ter de 6 a 14 dígitos.';
                $telefone = null;
            }
        }

        if ($logradouro === null || $numero === null || $bairro === null || $municipio === null || $uf === '') {
            return null;
        }

        return new Endereco(
            logradouro: $logradouro,
            numero: $numero,
            complemento: $complemento,
            bairro: $bairro,
            codigoMunicipio: $cMun,
            municipio: $municipio,
            uf: $uf,
            cep: $cep,
            telefone: $telefone,
        );
    }

    /**
     * @param array<mixed>|null $raw
     * @return list<ItemPedido>|null
     */
    private function itens(?array $raw, ?Difal $difalPedido): ?array
    {
        if ($raw === null || $raw === []) {
            $this->erros[] = 'itens deve ter ao menos um item.';

            return null;
        }
        if (!array_is_list($raw)) {
            $this->erros[] = 'itens deve ser uma lista.';

            return null;
        }
        if (count($raw) > 990) {
            $this->erros[] = 'itens aceita no máximo 990 linhas.';

            return null;
        }

        $itens = [];
        foreach ($raw as $indice => $item) {
            $n = $indice + 1;
            if (!is_array($item)) {
                $this->erros[] = 'Item ' . $n . ' inválido.';
                continue;
            }
            $codigo = $this->limite($this->string($item['codigo'] ?? null), 'itens[' . $n . '].codigo', 1, 60);
            $descricao = $this->limite($this->string($item['descricao'] ?? null), 'itens[' . $n . '].descricao', 1, 120);
            $ncm = Documento::digitos($this->string($item['ncm'] ?? null));
            if (preg_match('/^\d{8}$/', $ncm) !== 1) {
                $this->erros[] = 'itens[' . $n . '].ncm deve ter 8 dígitos.';
            }
            $unidade = $this->limite($this->string($item['unidade'] ?? 'UN'), 'itens[' . $n . '].unidade', 1, 6);
            $quantidade = $this->decimal($item['quantidade'] ?? null, 'itens[' . $n . '].quantidade', 4);
            $valorUnitario = $this->decimal($item['valor_unitario'] ?? null, 'itens[' . $n . '].valor_unitario', 10);
            $desconto = $this->decimal($item['valor_desconto'] ?? 0, 'itens[' . $n . '].valor_desconto', 2) ?? 0.0;
            $frete = $this->decimal($item['valor_frete'] ?? 0, 'itens[' . $n . '].valor_frete', 2) ?? 0.0;
            if ($quantidade !== null && $quantidade <= 0) {
                $this->erros[] = 'itens[' . $n . '].quantidade deve ser maior que zero.';
            }
            if ($valorUnitario !== null && $valorUnitario < 0) {
                $this->erros[] = 'itens[' . $n . '].valor_unitario não pode ser negativo.';
            }
            $origem = $this->inteiro($item['origem'] ?? 0, 'itens[' . $n . '].origem', 0, 8);
            $cfop = $this->cfopOpcional($item['cfop'] ?? null, 'itens[' . $n . '].cfop');
            $csosn = $this->codigoOpcional($item['csosn'] ?? null, 'itens[' . $n . '].csosn', 3);
            $cst = $this->codigoOpcional($item['cst'] ?? null, 'itens[' . $n . '].cst', 2);
            $pIcms = array_key_exists('p_icms', $item)
                ? $this->decimal($item['p_icms'], 'itens[' . $n . '].p_icms', 4)
                : null;
            $gtin = strtoupper(trim($this->string($item['gtin'] ?? 'SEM GTIN')));
            if ($gtin === '') {
                $gtin = 'SEM GTIN';
            }
            $difalItem = $this->difal(
                is_array($item['difal'] ?? null) ? $item['difal'] : null,
                'itens[' . $n . '].difal',
            ) ?? $difalPedido;

            if ($this->settings->simplesNacional()) {
                $csosn ??= $this->settings->csosnPadrao;
                if (!in_array($csosn, self::CSOSN_SUPORTADOS, true)) {
                    $this->erros[] = 'itens[' . $n . '].csosn ' . $csosn
                        . ' não é suportado nesta fase (' . implode(', ', self::CSOSN_SUPORTADOS) . ').';
                }
                if ($csosn === '101' && ($pIcms === null || $pIcms <= 0)) {
                    $this->erros[] = 'itens[' . $n . ']: CSOSN 101 exige p_icms com o percentual de crédito do Simples.';
                }
            } else {
                $cst ??= $this->settings->cstPadrao;
                if (!in_array($cst, self::CST_SUPORTADOS, true)) {
                    $this->erros[] = 'itens[' . $n . '].cst ' . $cst
                        . ' não é suportado nesta fase (' . implode(', ', self::CST_SUPORTADOS) . ').';
                }
                if ($cst === '00' && $pIcms === null) {
                    $this->erros[] = 'itens[' . $n . ']: CST 00 exige p_icms.';
                }
            }

            if ($codigo === null || $descricao === null || $unidade === null || $quantidade === null
                || $valorUnitario === null || $origem === null) {
                continue;
            }

            $vProd = round($quantidade * $valorUnitario, 2, PHP_ROUND_HALF_UP);
            if ($desconto > $vProd) {
                $this->erros[] = 'itens[' . $n . '].valor_desconto maior que o valor do item.';
            }

            $itens[] = new ItemPedido(
                nItem: $n,
                codigo: $codigo,
                descricao: $descricao,
                ncm: $ncm,
                cfop: $cfop,
                unidade: $unidade,
                quantidade: $quantidade,
                valorUnitario: $valorUnitario,
                valorProduto: $vProd,
                valorDesconto: $desconto,
                valorFrete: $frete,
                origem: $origem,
                csosn: $this->settings->simplesNacional() ? $csosn : null,
                cst: $this->settings->simplesNacional() ? null : $cst,
                pIcms: $pIcms,
                gtin: $gtin,
                difal: $difalItem,
            );
        }

        return $itens === [] ? null : $itens;
    }

    /**
     * @param list<ItemPedido>|null $itens
     */
    private function itemTemDifal(?array $itens): bool
    {
        if ($itens === null) {
            return false;
        }
        foreach ($itens as $item) {
            if ($item->difal !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<mixed>|null $raw
     * @return array{t_pag: string, x_pag: ?string, ind_pag: int}|null
     */
    private function pagamento(?array $raw): ?array
    {
        $raw ??= [];
        $tPag = $this->string($raw['t_pag'] ?? '15');
        if (!in_array($tPag, self::TPAG, true)) {
            $this->erros[] = 'pagamento.t_pag inválido.';
        }
        $xPag = $this->textoOpcional($raw['x_pag'] ?? null, 'pagamento.x_pag', 60);
        if ($tPag === '99' && $xPag === null) {
            $this->erros[] = 'pagamento.x_pag é obrigatório quando t_pag=99.';
        }
        $indPag = array_key_exists('indicador', $raw)
            ? $this->inteiro($raw['indicador'], 'pagamento.indicador', 0, 1)
            : 0;

        if ($indPag === null) {
            return null;
        }

        return [
            't_pag' => $tPag,
            'x_pag' => $xPag,
            'ind_pag' => $indPag,
        ];
    }

    /**
     * @param array<mixed>|null $raw
     */
    private function difal(?array $raw, string $campo): ?Difal
    {
        if ($raw === null) {
            return null;
        }
        $dest = $this->decimal($raw['p_icms_uf_dest'] ?? null, $campo . '.p_icms_uf_dest', 4);
        $inter = $this->decimal($raw['p_icms_inter'] ?? null, $campo . '.p_icms_inter', 2);
        $fcp = $this->decimal($raw['p_fcp_uf_dest'] ?? 0, $campo . '.p_fcp_uf_dest', 4) ?? 0.0;
        if ($inter !== null && !in_array($inter, [4.0, 7.0, 12.0], true)) {
            $this->erros[] = $campo . '.p_icms_inter deve ser 4, 7 ou 12.';
        }
        if ($dest === null || $inter === null) {
            return null;
        }
        if ($dest < 0 || $fcp < 0) {
            $this->erros[] = $campo . ' não aceita alíquota negativa.';
        }

        return new Difal($dest, $inter, $fcp);
    }

    private function cfopOpcional(mixed $valor, string $campo): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        $digitos = preg_replace('/\D/', '', $this->string($valor)) ?? '';
        if (preg_match('/^\d{4}$/', $digitos) !== 1) {
            $this->erros[] = $campo . ' deve ter 4 dígitos.';

            return null;
        }

        return $digitos;
    }

    private function codigoOpcional(mixed $valor, string $campo, int $tamanho): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        $digitos = preg_replace('/\D/', '', $this->string($valor)) ?? '';
        if (strlen($digitos) !== $tamanho) {
            $this->erros[] = $campo . ' deve ter ' . $tamanho . ' dígitos.';

            return null;
        }

        return $digitos;
    }

    /**
     * @param array<mixed> $body
     */
    private function texto(array $body, string $campo, int $min, int $max, bool $obrigatorio): ?string
    {
        if (!array_key_exists($campo, $body) || $body[$campo] === null || $body[$campo] === '') {
            if ($obrigatorio) {
                $this->erros[] = $campo . ' é obrigatório.';
            }

            return null;
        }

        return $this->limite($this->string($body[$campo]), $campo, $min, $max);
    }

    private function textoOpcional(mixed $valor, string $campo, int $max): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return $this->limite($this->string($valor), $campo, 1, $max);
    }

    private function limite(string $valor, string $campo, int $min, int $max): ?string
    {
        $valor = trim($valor);
        $tamanho = mb_strlen($valor);
        if ($tamanho < $min || $tamanho > $max) {
            $this->erros[] = $campo . ' deve ter entre ' . $min . ' e ' . $max . ' caracteres.';

            return null;
        }

        return $valor;
    }

    private function inteiro(mixed $valor, string $campo, int $min, int $max): ?int
    {
        if ($valor === null || $valor === '') {
            $this->erros[] = $campo . ' é obrigatório.';

            return null;
        }
        if (is_string($valor) && preg_match('/^\d+$/', $valor) === 1) {
            $valor = (int) $valor;
        }
        if (!is_int($valor)) {
            $this->erros[] = $campo . ' deve ser inteiro.';

            return null;
        }
        if ($valor < $min || $valor > $max) {
            $this->erros[] = $campo . ' fora da faixa ' . $min . '–' . $max . '.';

            return null;
        }

        return $valor;
    }

    private function decimal(mixed $valor, string $campo, int $casas): ?float
    {
        if ($valor === null || $valor === '') {
            $this->erros[] = $campo . ' é obrigatório.';

            return null;
        }
        if (is_string($valor)) {
            $valor = str_replace(',', '.', $valor);
        }
        if (!is_int($valor) && !is_float($valor) && !(is_string($valor) && is_numeric($valor))) {
            $this->erros[] = $campo . ' deve ser numérico.';

            return null;
        }

        return round((float) $valor, $casas, PHP_ROUND_HALF_UP);
    }

    private function bool(mixed $valor, string $campo): bool
    {
        if (is_bool($valor)) {
            return $valor;
        }
        if ($valor === 1 || $valor === '1' || $valor === 'true') {
            return true;
        }
        if ($valor === 0 || $valor === '0' || $valor === 'false') {
            return false;
        }
        $this->erros[] = $campo . ' deve ser booleano.';

        return false;
    }

    private function string(mixed $valor): string
    {
        if (is_string($valor)) {
            return $valor;
        }
        if (is_int($valor) || is_float($valor)) {
            return (string) $valor;
        }

        return '';
    }
}
