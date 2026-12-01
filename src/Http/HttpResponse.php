<?php

declare(strict_types=1);

namespace InvoiceEngine\Http;

final class HttpResponse
{
    /**
     * @param array<string, mixed> $body
     */
    public function __construct(
        public readonly int $status,
        public readonly array $body,
    ) {
    }
}
