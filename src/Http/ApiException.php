<?php

declare(strict_types=1);

namespace InvoiceEngine\Http;

use RuntimeException;

final class ApiException extends RuntimeException
{
    /**
     * @param array<string, mixed> $extra
     */
    public function __construct(
        public readonly int $status,
        public readonly string $erro,
        public readonly array $extra = [],
    ) {
        $mensagem = $extra['mensagem'] ?? $erro;
        parent::__construct(is_string($mensagem) ? $mensagem : $erro);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_merge([
            'erro' => $this->erro,
            'mensagem' => $this->getMessage(),
        ], $this->extra);
    }
}
