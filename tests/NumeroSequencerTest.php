<?php

declare(strict_types=1);

namespace InvoiceEngine\Tests;

use InvoiceEngine\NFe\NumeroSequencer;
use InvoiceEngine\Tests\Support\Fixture;
use InvoiceEngine\Tests\Support\SpyAuthorizer;
use PHPUnit\Framework\TestCase;

final class NumeroSequencerTest extends TestCase
{
    private function dir(): string
    {
        return sys_get_temp_dir() . '/invoice-seq-' . bin2hex(random_bytes(4));
    }

    public function testSementeEAlocacao(): void
    {
        $s = new NumeroSequencer($this->dir(), ['2' => 50]);
        $this->assertSame(51, $s->proximo(2, 1));
        $this->assertSame(51, $s->proximo(2, 1));
        $this->assertSame(51, $s->alocar(2, 1));
        $this->assertSame(52, $s->alocar(2, 1));
        $this->assertSame(51, $s->alocar(2, 2)); // arquivo separado por tpAmb; semente "2" vale p/ ambos
    }

    public function testManualAvancaEDevolve(): void
    {
        $s = new NumeroSequencer($this->dir(), ['2:1' => 50]);
        $s->registrarManual(2, 1, 40);
        $this->assertSame(50, $s->ultimo(2, 1));
        $s->registrarManual(2, 1, 60);
        $this->assertSame(61, $s->proximo(2, 1));
        $n = $s->alocar(2, 1);
        $this->assertTrue($s->liberar(2, 1, $n));
        $this->assertSame(61, $s->proximo(2, 1));
        $s->alocar(2, 1);
        $s->alocar(2, 1);
        $this->assertFalse($s->liberar(2, 1, 61));
    }

    public function testPayloadSemNumeroAlocaAutomatico(): void
    {
        $settings = Fixture::settings();
        $kernel = \InvoiceEngine\Http\App::create($settings);
        $payload = Fixture::payload('SP');
        unset($payload['numero']);
        $r = $kernel->handle('POST', '/nfe/emitir', ['Authorization' => 'Bearer token-de-teste'], json_encode($payload) ?: '');
        $this->assertSame(200, $r->status, json_encode($r->body) ?: '');
        $this->assertTrue($r->body['numero_automatico']);
        $this->assertSame(1, $r->body['numero']);
        // dry-run devolve o número
        $p = $kernel->handle('GET', '/nfe/proximo?serie=1', ['Authorization' => 'Bearer token-de-teste'], '');
        $this->assertSame(1, $p->body['proximo']);
        $this->assertSame(401, $kernel->handle('GET', '/nfe/proximo', [], '')->status);
    }
}
