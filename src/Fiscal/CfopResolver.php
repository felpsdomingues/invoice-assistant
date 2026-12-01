<?php

declare(strict_types=1);

namespace InvoiceEngine\Fiscal;

use InvoiceEngine\Http\ApiException;
use InvalidArgumentException;

/**
 * CFOP de venda pela UF do destinatário.
 * Mesma UF do emitente → 5.xxx. UF diferente → 6.xxx.
 * Não existe par entrada/saída neste motor.
 */
final class CfopResolver
{
    private readonly string $vendaMesmaUf;
    private readonly string $vendaOutraUf;

    public function __construct(string $vendaMesmaUf, string $vendaOutraUf)
    {
        $this->vendaMesmaUf = self::exigirGrupo($vendaMesmaUf, '5', 'NFE_CFOP_VENDA_MESMA_UF');
        $this->vendaOutraUf = self::exigirGrupo($vendaOutraUf, '6', 'NFE_CFOP_VENDA_OUTRA_UF');
    }

    public function resolve(
        string $ufEmitente,
        string $ufDestinatario,
        ?string $override,
        string $origemOverride,
    ): CfopDecisao {
        $mesma = Uf::normalizar($ufEmitente) === Uf::normalizar($ufDestinatario);
        $grupoEsperado = $mesma ? '5' : '6';
        $padrao = $mesma ? $this->vendaMesmaUf : $this->vendaOutraUf;
        $idDest = $mesma ? 1 : 2;

        if ($override === null || trim($override) === '') {
            return new CfopDecisao(
                $padrao,
                $idDest,
                $mesma,
                $mesma ? 'config_mesma_uf' : 'config_outra_uf',
            );
        }

        $cfop = self::digitos($override);
        $grupo = $cfop[0] ?? '';
        if (!in_array($grupo, ['5', '6'], true)) {
            throw new ApiException(422, 'cfop_invalido', [
                'mensagem' => 'CFOP ' . $cfop . ' não é de venda. Este motor emite venda '
                    . 'dentro do estado (5.xxx) ou fora do estado (6.xxx), escolhido pela UF '
                    . 'do destinatário. CFOP de entrada não entra no modelo.',
                'cfop_informado' => $cfop,
            ]);
        }
        if ($grupo !== $grupoEsperado) {
            $onde = $mesma
                ? 'na mesma UF do emitente (venda interna, 5.xxx)'
                : 'em outra UF (venda interestadual, 6.xxx)';
            throw new ApiException(422, 'cfop_incompativel_com_uf', [
                'mensagem' => 'CFOP ' . $cfop . ' não fecha com o destinatário ' . $onde
                    . '. Omita cfop para usar o padrão ' . $padrao . '.',
                'cfop_informado' => $cfop,
                'cfop_padrao' => $padrao,
            ]);
        }

        return new CfopDecisao($cfop, $idDest, $mesma, $origemOverride);
    }

    public static function digitos(string $cfop): string
    {
        $digitos = preg_replace('/\D/', '', $cfop) ?? '';
        if (preg_match('/^\d{4}$/', $digitos) !== 1) {
            throw new ApiException(422, 'cfop_invalido', [
                'mensagem' => 'CFOP deve ter 4 dígitos (ex.: 5102 ou 6.102).',
                'cfop_informado' => $cfop,
            ]);
        }

        return $digitos;
    }

    private static function exigirGrupo(string $cfop, string $grupo, string $chave): string
    {
        $digitos = preg_replace('/\D/', '', $cfop) ?? '';
        if (preg_match('/^\d{4}$/', $digitos) !== 1 || $digitos[0] !== $grupo) {
            throw new InvalidArgumentException(
                $chave . ' deve ser um CFOP de venda ' . $grupo . '.xxx (recebido: ' . $cfop . ').'
            );
        }

        return $digitos;
    }
}
