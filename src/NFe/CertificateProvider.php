<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

use NFePHP\Common\Certificate;
use RuntimeException;

/**
 * Lê o A1 só das variáveis NFE_CERT_PATH e NFE_CERT_PASS.
 * Não há caminho padrão e o repositório não carrega certificado.
 */
final class CertificateProvider
{
    public function __construct(
        private readonly ?string $path,
        private readonly ?string $password,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->path !== null && $this->path !== '';
    }

    public function isReadable(): bool
    {
        return $this->isConfigured() && is_file((string) $this->path) && is_readable((string) $this->path);
    }

    public function load(): Certificate
    {
        if (!$this->isReadable()) {
            throw new RuntimeException('Certificado A1 não está legível. Confira NFE_CERT_PATH.');
        }
        $content = file_get_contents((string) $this->path);
        if ($content === false || $content === '') {
            throw new RuntimeException('Não foi possível ler o arquivo de NFE_CERT_PATH.');
        }

        return Certificate::readPfx($content, (string) $this->password);
    }
}
