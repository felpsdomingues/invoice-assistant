<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

use RuntimeException;

/**
 * Contador atômico de nNF por (série, tpAmb), persistido em JSON com flock.
 * Guarda o último número consumido. Semente (quando o arquivo não existe)
 * vem de $sementes["{serie}:{tpAmb}"] ou $sementes["{serie}"].
 */
final class NumeroSequencer
{
    /**
     * @param array<string, int> $sementes
     */
    public function __construct(
        private readonly string $dir,
        private readonly array $sementes = [],
    ) {
    }

    public function proximo(int $serie, int $tpAmb): int
    {
        return $this->comLock($serie, $tpAmb, static fn (int $ultimo): array => [$ultimo, $ultimo + 1]);
    }

    public function ultimo(int $serie, int $tpAmb): int
    {
        return $this->comLock($serie, $tpAmb, static fn (int $ultimo): array => [$ultimo, $ultimo]);
    }

    public function alocar(int $serie, int $tpAmb): int
    {
        return $this->comLock($serie, $tpAmb, static fn (int $ultimo): array => [$ultimo + 1, $ultimo + 1]);
    }

    /** Número manual: avança o contador se n >= atual. */
    public function registrarManual(int $serie, int $tpAmb, int $numero): void
    {
        $this->comLock($serie, $tpAmb, static fn (int $ultimo): array => [max($ultimo, $numero), 0]);
    }

    /** Devolve o número se ele ainda for o último alocado (rejeição sem uso na SEFAZ). */
    public function liberar(int $serie, int $tpAmb, int $numero): bool
    {
        return (bool) $this->comLock(
            $serie,
            $tpAmb,
            static fn (int $ultimo): array => $ultimo === $numero ? [$numero - 1, 1] : [$ultimo, 0],
        );
    }

    /**
     * @param callable(int): array{0:int,1:int} $fn retorna [novoUltimo, retorno]
     */
    private function comLock(int $serie, int $tpAmb, callable $fn): int
    {
        if (!is_dir($this->dir) && !mkdir($this->dir, 0775, true) && !is_dir($this->dir)) {
            throw new RuntimeException('Não foi possível criar o diretório do contador nNF.');
        }
        $arquivo = rtrim($this->dir, '/') . '/serie-' . $serie . '-tpamb-' . $tpAmb . '.json';
        $fh = fopen($arquivo, 'c+');
        if ($fh === false) {
            throw new RuntimeException('Não foi possível abrir o contador nNF.');
        }
        try {
            if (!flock($fh, LOCK_EX)) {
                throw new RuntimeException('Não foi possível travar o contador nNF.');
            }
            $raw = stream_get_contents($fh);
            $dados = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
            if (is_array($dados) && isset($dados['ultimo']) && is_int($dados['ultimo'])) {
                $ultimo = $dados['ultimo'];
            } else {
                $ultimo = $this->sementes[$serie . ':' . $tpAmb] ?? $this->sementes[(string) $serie] ?? 0;
            }
            [$novo, $retorno] = $fn($ultimo);
            if ($novo !== $ultimo || !is_array($dados)) {
                $json = json_encode([
                    'serie' => $serie,
                    'tp_amb' => $tpAmb,
                    'ultimo' => $novo,
                    'atualizado_em' => date(DATE_ATOM),
                ], JSON_THROW_ON_ERROR);
                ftruncate($fh, 0);
                rewind($fh);
                fwrite($fh, $json . "\n");
                fflush($fh);
            }

            return $retorno;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    /**
     * Lê sementes do ambiente: NFE_ULTIMO_NUMERO_SERIE_<n>=<ultimo>.
     *
     * @return array<string, int>
     */
    public static function sementesDoAmbiente(): array
    {
        $sementes = [];
        $env = array_merge(getenv() ?: [], $_ENV);
        foreach ($env as $k => $v) {
            if (preg_match('/^NFE_ULTIMO_NUMERO_SERIE_(\d+)$/', (string) $k, $m) === 1 && preg_match('/^\d+$/', (string) $v) === 1) {
                $sementes[$m[1]] = (int) $v;
            }
        }

        return $sementes;
    }
}
