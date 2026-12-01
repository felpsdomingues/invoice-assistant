<?php

declare(strict_types=1);

namespace InvoiceEngine\NFe;

use RuntimeException;

final class DocumentStore
{
    public function __construct(
        private readonly string $storageDir,
        private readonly string $projectRoot,
    ) {
    }

    public function save(string $subdir, string $filename, string $contents): string
    {
        $dir = rtrim($this->storageDir, '/') . '/' . $subdir;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar o diretório de ' . $subdir . '.');
        }
        $absolute = $dir . '/' . $filename;
        if (file_put_contents($absolute, $contents) === false) {
            throw new RuntimeException('Não foi possível gravar ' . $filename . '.');
        }

        $root = rtrim($this->projectRoot, '/') . '/';
        if (str_starts_with($absolute, $root)) {
            return substr($absolute, strlen($root));
        }

        return $absolute;
    }
}
