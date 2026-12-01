<?php

declare(strict_types=1);

namespace InvoiceEngine\Tests\Support;

use InvoiceEngine\Config\Emitente;
use InvoiceEngine\Config\Settings;

final class Fixture
{
    /**
     * CNPJ com dígito verificador válido, usado só para a biblioteca aceitar o XML.
     * Não é o CNPJ da Retail Co.
     */
    public const CNPJ_PLACEHOLDER = '11222333000181';

    public static function settings(
        string $cfopMesmaUf = '5102',
        string $cfopOutraUf = '6102',
        int $crt = 1,
        ?string $certPath = null,
    ): Settings {
        return new Settings(
            apiToken: 'token-de-teste',
            emitente: new Emitente(
                cnpj: self::CNPJ_PLACEHOLDER,
                ie: '123456789011',
                razao: 'Retail Co PLACEHOLDER HOMOLOG',
                fantasia: 'Retail Co',
                crt: $crt,
                uf: 'SP',
                cMun: '3550308',
                municipio: 'Sao Paulo',
                logradouro: 'Rua Exemplo',
                numero: '100',
                complemento: null,
                bairro: 'Centro',
                cep: '01001000',
                fone: '1100000000',
            ),
            cfopVendaMesmaUf: $cfopMesmaUf,
            cfopVendaOutraUf: $cfopOutraUf,
            seriePadrao: 1,
            indFinal: 1,
            indPres: 1,
            indIntermed: 0,
            modFrete: 9,
            pisCst: '49',
            cofinsCst: '49',
            csosnPadrao: '102',
            cstPadrao: '00',
            verProc: 'invoice-engine-v1',
            respTecCnpj: null,
            respTecContato: null,
            respTecEmail: null,
            respTecFone: null,
            certPath: $certPath,
            certPass: null,
            storageDir: sys_get_temp_dir() . '/invoice-engine-' . bin2hex(random_bytes(4)),
            projectRoot: dirname(__DIR__, 2),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(string $uf = 'SP', ?string $cfop = null): array
    {
        $municipio = $uf === 'RJ'
            ? ['codigo_municipio' => '3304557', 'municipio' => 'Rio de Janeiro', 'cep' => '20040020']
            : ['codigo_municipio' => '3550308', 'municipio' => 'Sao Paulo', 'cep' => '01001000'];

        $body = [
            'natureza_operacao' => 'Venda de mercadoria',
            'numero' => 10,
            'destinatario' => [
                'documento' => '12345678909',
                'nome' => 'Cliente Exemplo',
                'indicador_ie' => 9,
                'email' => 'customer@example.com',
                'endereco' => [
                    'logradouro' => 'Rua das Flores',
                    'numero' => '100',
                    'bairro' => 'Centro',
                    'codigo_municipio' => $municipio['codigo_municipio'],
                    'municipio' => $municipio['municipio'],
                    'uf' => $uf,
                    'cep' => $municipio['cep'],
                ],
            ],
            'itens' => [[
                'codigo' => 'SKU-1',
                'descricao' => 'Camiseta algodao',
                'ncm' => '61091000',
                'unidade' => 'UN',
                'quantidade' => 2,
                'valor_unitario' => 49.9,
                'origem' => 0,
            ]],
            'pagamento' => ['t_pag' => '15'],
        ];
        if ($cfop !== null) {
            $body['cfop'] = $cfop;
        }

        return $body;
    }
}
