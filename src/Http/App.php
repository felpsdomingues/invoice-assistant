<?php

declare(strict_types=1);

namespace InvoiceEngine\Http;

use InvoiceEngine\Config\Settings;
use InvoiceEngine\NFe\CertificateProvider;
use InvoiceEngine\NFe\DanfeRenderer;
use InvoiceEngine\NFe\DocumentStore;
use InvoiceEngine\NFe\EmitirService;
use InvoiceEngine\NFe\NFeXmlBuilder;
use InvoiceEngine\NFe\NumeroSequencer;
use InvoiceEngine\NFe\SefazAuthorizer;

final class App
{
    public static function create(?Settings $settings = null): Kernel
    {
        $settings ??= Settings::fromEnvironment();
        $certificates = new CertificateProvider($settings->certPath, $settings->certPass);
        $sequencer = new NumeroSequencer(
            rtrim($settings->storageDir, '/') . '/seq',
            NumeroSequencer::sementesDoAmbiente(),
        );
        $service = new EmitirService(
            $settings,
            new NFeXmlBuilder($settings),
            $certificates,
            new SefazAuthorizer($settings, $certificates),
            new DanfeRenderer($settings->tpAmb),
            new DocumentStore($settings->storageDir, $settings->projectRoot),
            $sequencer,
        );

        return new Kernel($settings, $service, $certificates, $sequencer);
    }
}
