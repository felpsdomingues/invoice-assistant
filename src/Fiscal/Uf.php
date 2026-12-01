<?php

declare(strict_types=1);

namespace InvoiceEngine\Fiscal;

use InvalidArgumentException;

final class Uf
{
    /** @var array<string, int> */
    public const CODES = [
        'AC' => 12,
        'AL' => 27,
        'AM' => 13,
        'AP' => 16,
        'BA' => 29,
        'CE' => 23,
        'DF' => 53,
        'ES' => 32,
        'GO' => 52,
        'MA' => 21,
        'MG' => 31,
        'MS' => 50,
        'MT' => 51,
        'PA' => 15,
        'PB' => 25,
        'PE' => 26,
        'PI' => 22,
        'PR' => 41,
        'RJ' => 33,
        'RN' => 24,
        'RO' => 11,
        'RR' => 14,
        'RS' => 43,
        'SC' => 42,
        'SE' => 28,
        'SP' => 35,
        'TO' => 17,
    ];

    public static function normalizar(string $uf): string
    {
        return strtoupper(trim($uf));
    }

    public static function valida(string $uf): string
    {
        $uf = self::normalizar($uf);
        if (!isset(self::CODES[$uf])) {
            throw new InvalidArgumentException('UF inválida: ' . $uf);
        }

        return $uf;
    }

    public static function codigo(string $uf): int
    {
        return self::CODES[self::valida($uf)];
    }

    public static function municipioCombina(string $codigoMunicipio, string $uf): bool
    {
        $prefixo = str_pad((string) self::codigo($uf), 2, '0', STR_PAD_LEFT);

        return str_starts_with($codigoMunicipio, $prefixo);
    }
}
