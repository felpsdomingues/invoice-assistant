<?php

declare(strict_types=1);

namespace InvoiceEngine\Fiscal;

final class Documento
{
    public static function digitos(string $valor): string
    {
        return preg_replace('/\D/', '', $valor) ?? '';
    }

    public static function cpfValido(string $digitos): bool
    {
        if (strlen($digitos) !== 11 || preg_match('/^(\d)\1{10}$/', $digitos) === 1) {
            return false;
        }

        return self::digito($digitos, 9) && self::digito($digitos, 10);
    }

    public static function cnpjValido(string $digitos): bool
    {
        if (strlen($digitos) !== 14 || preg_match('/^(\d)\1{13}$/', $digitos) === 1) {
            return false;
        }

        return self::digitoCnpj($digitos, 12) && self::digitoCnpj($digitos, 13);
    }

    /**
     * @return 'cpf'|'cnpj'|null
     */
    public static function tipo(string $digitos): ?string
    {
        if (self::cpfValido($digitos)) {
            return 'cpf';
        }
        if (self::cnpjValido($digitos)) {
            return 'cnpj';
        }

        return null;
    }

    private static function digito(string $digitos, int $posicao): bool
    {
        $soma = 0;
        $peso = $posicao + 1;
        for ($i = 0; $i < $posicao; $i++) {
            $soma += (int) $digitos[$i] * $peso;
            $peso--;
        }
        $resto = $soma % 11;
        $esperado = $resto < 2 ? 0 : 11 - $resto;

        return (int) $digitos[$posicao] === $esperado;
    }

    private static function digitoCnpj(string $digitos, int $posicao): bool
    {
        $pesos = $posicao === 12
            ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]
            : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $soma = 0;
        foreach ($pesos as $i => $peso) {
            $soma += (int) $digitos[$i] * $peso;
        }
        $resto = $soma % 11;
        $esperado = $resto < 2 ? 0 : 11 - $resto;

        return (int) $digitos[$posicao] === $esperado;
    }
}
