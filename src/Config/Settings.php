<?php

declare(strict_types=1);

namespace InvoiceEngine\Config;

use InvoiceEngine\Fiscal\CfopResolver;
use InvoiceEngine\Fiscal\Documento;
use InvoiceEngine\Fiscal\Uf;
use InvalidArgumentException;

final class Settings
{
    public const TP_AMB = 2;
    public const MODELO = 55;
    public const LAYOUT = '4.00';
    public const SCHEMES = 'PL_009_V4';
    public const NOME_HOMOLOGACAO = 'NF-E EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL';

    public function __construct(
        public readonly string $apiToken,
        public readonly Emitente $emitente,
        public readonly string $cfopVendaMesmaUf,
        public readonly string $cfopVendaOutraUf,
        public readonly int $seriePadrao,
        public readonly int $indFinal,
        public readonly int $indPres,
        public readonly int $indIntermed,
        public readonly int $modFrete,
        public readonly string $pisCst,
        public readonly string $cofinsCst,
        public readonly string $csosnPadrao,
        public readonly string $cstPadrao,
        public readonly string $verProc,
        public readonly ?string $respTecCnpj,
        public readonly ?string $respTecContato,
        public readonly ?string $respTecEmail,
        public readonly ?string $respTecFone,
        public readonly ?string $certPath,
        public readonly ?string $certPass,
        public readonly string $storageDir,
        public readonly string $projectRoot,
        public readonly int $tpAmb = self::TP_AMB,
    ) {
        if (!in_array($this->tpAmb, [1, 2], true)) {
            throw new InvalidArgumentException('NFE_TP_AMB deve ser 1 (produção) ou 2 (homologação).');
        }
        if ($this->tpAmb === 1 && (Env::get('NFE_PRODUCAO_LIBERADA', '') ?? '') !== '1') {
            throw new InvalidArgumentException(
                'tpAmb=1 (produção) exige NFE_PRODUCAO_LIBERADA=1; sem isso só tpAmb=2.'
            );
        }

        new CfopResolver($this->cfopVendaMesmaUf, $this->cfopVendaOutraUf);

        if (!in_array($this->emitente->crt, [1, 2, 3, 4], true)) {
            throw new InvalidArgumentException('NFE_EMIT_CRT deve ser 1, 2, 3 ou 4.');
        }
        if ($this->seriePadrao < 0 || $this->seriePadrao > 999) {
            throw new InvalidArgumentException('NFE_SERIE deve estar entre 0 e 999.');
        }
        if (!in_array($this->indFinal, [0, 1], true)) {
            throw new InvalidArgumentException('NFE_IND_FINAL deve ser 0 ou 1.');
        }
        if (!in_array($this->indPres, [0, 1, 2, 3, 4, 5, 9], true)) {
            throw new InvalidArgumentException('NFE_IND_PRES inválido.');
        }
        if (!in_array($this->indIntermed, [0, 1], true)) {
            throw new InvalidArgumentException('NFE_IND_INTERMED deve ser 0 ou 1.');
        }
        if (!in_array($this->modFrete, [0, 1, 2, 3, 4, 9], true)) {
            throw new InvalidArgumentException('NFE_MOD_FRETE inválido.');
        }
        if (preg_match('/^\d{2}$/', $this->pisCst) !== 1 || preg_match('/^\d{2}$/', $this->cofinsCst) !== 1) {
            throw new InvalidArgumentException('NFE_PIS_CST e NFE_COFINS_CST devem ter 2 dígitos.');
        }
        if (preg_match('/^\d{3}$/', $this->csosnPadrao) !== 1) {
            throw new InvalidArgumentException('NFE_CSOSN_PADRAO deve ter 3 dígitos.');
        }
        if (preg_match('/^\d{2}$/', $this->cstPadrao) !== 1) {
            throw new InvalidArgumentException('NFE_CST_PADRAO deve ter 2 dígitos.');
        }
        if ($this->verProc === '' || strlen($this->verProc) > 20) {
            throw new InvalidArgumentException('NFE_VER_PROC deve ter de 1 a 20 caracteres.');
        }

        $this->assertResponsavelTecnico();
        if ($this->emitente->uf !== '') {
            Uf::valida($this->emitente->uf);
        }
        if ($this->emitente->cnpj !== '' && !Documento::cnpjValido($this->emitente->cnpj)) {
            throw new InvalidArgumentException('NFE_EMIT_CNPJ não passa no dígito verificador.');
        }
        if ($this->emitente->cMun !== '' && $this->emitente->uf !== ''
            && !Uf::municipioCombina($this->emitente->cMun, $this->emitente->uf)) {
            throw new InvalidArgumentException('NFE_EMIT_CMUN não pertence à NFE_EMIT_UF.');
        }
    }

    public function isProducao(): bool
    {
        return $this->tpAmb === 1;
    }

    public function ambienteLabel(): string
    {
        return $this->isProducao() ? 'producao' : 'homologacao';
    }

    public static function fromEnvironment(?string $projectRoot = null): self
    {
        $root = $projectRoot ?? dirname(__DIR__, 2);
        $tpAmb = (int) (Env::get('NFE_TP_AMB', '2') ?? '2');
        $storage = Env::get('NFE_STORAGE_DIR', $root . '/storage') ?? ($root . '/storage');
        if (!str_starts_with($storage, '/')) {
            $storage = $root . '/' . $storage;
        }

        $emitente = new Emitente(
            cnpj: Documento::digitos((string) Env::get('NFE_EMIT_CNPJ', '')),
            ie: self::ie((string) Env::get('NFE_EMIT_IE', '')),
            razao: trim((string) Env::get('NFE_EMIT_RAZAO', '')),
            fantasia: self::nullable(Env::get('NFE_EMIT_FANTASIA')),
            crt: (int) (Env::get('NFE_EMIT_CRT', '1') ?? '1'),
            uf: strtoupper(trim((string) Env::get('NFE_EMIT_UF', ''))),
            cMun: Documento::digitos((string) Env::get('NFE_EMIT_CMUN', '')),
            municipio: trim((string) Env::get('NFE_EMIT_MUNICIPIO', '')),
            logradouro: trim((string) Env::get('NFE_EMIT_LOGRADOURO', '')),
            numero: trim((string) Env::get('NFE_EMIT_NUMERO', '')),
            complemento: self::nullable(Env::get('NFE_EMIT_COMPLEMENTO')),
            bairro: trim((string) Env::get('NFE_EMIT_BAIRRO', '')),
            cep: Documento::digitos((string) Env::get('NFE_EMIT_CEP', '')),
            fone: self::nullableDigits(Env::get('NFE_EMIT_FONE')),
        );

        return new self(
            apiToken: (string) Env::get('NFE_API_TOKEN', ''),
            emitente: $emitente,
            cfopVendaMesmaUf: (string) Env::get('NFE_CFOP_VENDA_MESMA_UF', '5102'),
            cfopVendaOutraUf: (string) Env::get('NFE_CFOP_VENDA_OUTRA_UF', '6102'),
            seriePadrao: (int) (Env::get('NFE_SERIE', '1') ?? '1'),
            indFinal: (int) (Env::get('NFE_IND_FINAL', '1') ?? '1'),
            indPres: (int) (Env::get('NFE_IND_PRES', '1') ?? '1'),
            indIntermed: (int) (Env::get('NFE_IND_INTERMED', '0') ?? '0'),
            modFrete: (int) (Env::get('NFE_MOD_FRETE', '9') ?? '9'),
            pisCst: (string) Env::get('NFE_PIS_CST', '49'),
            cofinsCst: (string) Env::get('NFE_COFINS_CST', '49'),
            csosnPadrao: (string) Env::get('NFE_CSOSN_PADRAO', '102'),
            cstPadrao: (string) Env::get('NFE_CST_PADRAO', '00'),
            verProc: (string) Env::get('NFE_VER_PROC', 'invoice-engine-v1'),
            respTecCnpj: self::nullableDigits(Env::get('NFE_RESP_TEC_CNPJ')),
            respTecContato: self::nullable(Env::get('NFE_RESP_TEC_CONTATO')),
            respTecEmail: self::nullable(Env::get('NFE_RESP_TEC_EMAIL')),
            respTecFone: self::nullableDigits(Env::get('NFE_RESP_TEC_FONE')),
            certPath: self::nullable(Env::get('NFE_CERT_PATH')),
            certPass: Env::get('NFE_CERT_PASS'),
            storageDir: $storage,
            projectRoot: $root,
            tpAmb: $tpAmb,
        );
    }

    public function cfopResolver(): CfopResolver
    {
        return new CfopResolver($this->cfopVendaMesmaUf, $this->cfopVendaOutraUf);
    }

    public function simplesNacional(): bool
    {
        return in_array($this->emitente->crt, [1, 2, 4], true);
    }

    public function responsavelTecnicoCompleto(): bool
    {
        return $this->respTecCnpj !== null
            && $this->respTecContato !== null
            && $this->respTecEmail !== null
            && $this->respTecFone !== null;
    }

    private function assertResponsavelTecnico(): void
    {
        $preenchidos = array_filter([
            $this->respTecCnpj,
            $this->respTecContato,
            $this->respTecEmail,
            $this->respTecFone,
        ], static fn (?string $valor): bool => $valor !== null && $valor !== '');
        if ($preenchidos !== [] && count($preenchidos) !== 4) {
            throw new InvalidArgumentException(
                'Responsável técnico: preencha NFE_RESP_TEC_CNPJ, NFE_RESP_TEC_CONTATO, '
                . 'NFE_RESP_TEC_EMAIL e NFE_RESP_TEC_FONE, ou deixe os quatro vazios.'
            );
        }
        if ($this->respTecCnpj !== null && !Documento::cnpjValido($this->respTecCnpj)) {
            throw new InvalidArgumentException('NFE_RESP_TEC_CNPJ não passa no dígito verificador.');
        }
    }

    private static function nullable(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $valor = trim($valor);

        return $valor === '' ? null : $valor;
    }

    private static function nullableDigits(?string $valor): ?string
    {
        if ($valor === null || trim($valor) === '') {
            return null;
        }
        $digitos = Documento::digitos($valor);

        return $digitos === '' ? null : $digitos;
    }

    private static function ie(string $valor): string
    {
        $valor = trim($valor);
        if (strtoupper($valor) === 'ISENTO') {
            return 'ISENTO';
        }

        return Documento::digitos($valor);
    }
}
