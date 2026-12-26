<?php

declare(strict_types=1);

namespace PayumNano;

use League\Uri\Uri;
use Payum\Core\Gateway\GatewayInterface;
use Payum\Core\Metadata\Logo;
use Payum\Core\Metadata\Logo\Path;
use PayumNano\Handler\CaptureHandler;
use PayumNano\Handler\SyncHandler;

final class NanoGateway implements GatewayInterface
{
    public function name(): string
    {
        return 'Nano';
    }

    public function logo(): Logo
    {
        return Path::create(__DIR__ . '/Resources/logo.svg');
    }

    public function websiteUrl(): Uri
    {
        return Uri::new('https://nano.org');
    }

    public function configClass(): string
    {
        return NanoConfig::class;
    }

    public function handlers(): array
    {
        return [
            CaptureHandler::class,
            SyncHandler::class,
        ];
    }
}
