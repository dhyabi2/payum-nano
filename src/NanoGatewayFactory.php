<?php

declare(strict_types=1);

namespace PayumNano;

use Payum\Core\Bridge\Spl\ArrayObject;
use Payum\Core\GatewayFactory;
use PayumNano\Action\CaptureAction;
use PayumNano\Action\ConvertPaymentAction;
use PayumNano\Action\StatusAction;
use PayumNano\Action\SyncAction;

/**
 * Options: "account" (required), "rpc_url" and "claims" (a BlockClaims store, required with an rpc_url).
 */
final class NanoGatewayFactory extends GatewayFactory
{
    protected function populateConfig(ArrayObject $config): void
    {
        $config->defaults([
            'payum.factory_name' => 'nano',
            'payum.factory_title' => 'Nano',
            'payum.action.capture' => new CaptureAction(),
            'payum.action.status' => new StatusAction(),
            'payum.action.sync' => new SyncAction(),
            'payum.action.convert_payment' => new ConvertPaymentAction(),
        ]);

        if (false == $config['payum.api']) {
            $config['payum.default_options'] = [
                'account' => '',
                'rpc_url' => null,
                'claims' => null,
            ];
            $config->defaults($config['payum.default_options']);
            $config['payum.required_options'] = ['account'];

            $config['payum.api'] = static function (ArrayObject $config): Api {
                $config->validateNotEmpty($config['payum.required_options']);

                $rpcUrl = $config['rpc_url'];

                return new Api(
                    (string) $config['account'],
                    null === $rpcUrl || '' === $rpcUrl ? null : (string) $rpcUrl,
                    $config['claims'],
                    $config['payum.http_client'],
                    $config['httplug.message_factory'],
                );
            };
        }
    }
}
