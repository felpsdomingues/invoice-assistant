<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

final class EmitirResultado
{
    /**
     * @param array<string, mixed> $body
     */
    public function __construct(
        public readonly int $httpStatus,
        public readonly array $body,
    ) {
    }
}
