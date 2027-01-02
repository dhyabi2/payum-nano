<?php

declare(strict_types=1);

namespace PayumNano;

use Payum\Core\Bridge\Spl\ArrayObject;
use Payum\Core\GatewayFactory;
use PayumNano\Action\CaptureAction;
use PayumNano\Action\ConvertPaymentAction;
use PayumNano\Action\StatusAction;
use PayumNano\Action\SyncAction;
use function array_replace;
use function filter_var;
use const FILTER_VALIDATE_BOOLEAN;

/**
 * Options: "account" (required); "rpc_url"; "claims" (a BlockClaims store) or "claims_dir" (a directory for
 * FileBlockClaims), one of them required with an rpc_url; "rate_url" to take payments priced in other currencies;
 * "tag_amounts" to make every amount distinct; "payum.template.pay" to replace the payment page (empty for none).
 */
final class NanoGatewayFactory extends GatewayFactory
{
    protected function populateConfig(ArrayObject $config): void
    {
        $config->defaults([
            'payum.factory_name' => 'nano',
            'payum.factory_title' => 'Nano',
            'payum.template.pay' => '@PayumNano/pay.html.twig',
            'payum.action.capture' => static fn (ArrayObject $config): CaptureAction => new CaptureAction($config['payum.template.pay'] ?: null),
            'payum.action.status' => new StatusAction(),
            'payum.action.sync' => new SyncAction(),
            'payum.action.convert_payment' => new ConvertPaymentAction(),
        ]);

        $config['payum.paths'] = array_replace([
            'PayumNano' => __DIR__ . '/Resources/views',
        ], $config['payum.paths'] ?: []);

        if (false == $config['payum.api']) {
            $config['payum.default_options'] = [
                'account' => '',
                'rpc_url' => null,
                'claims' => null,
                'claims_dir' => null,
                'rate_url' => null,
                'tag_amounts' => false,
            ];
            $config->defaults($config['payum.default_options']);
            $config['payum.required_options'] = ['account'];

            $config['payum.api'] = static function (ArrayObject $config): Api {
                $config->validateNotEmpty($config['payum.required_options']);

                $text = static fn (mixed $value): ?string => null === $value || '' === $value ? null : (string) $value;
                $claims = $config['claims'];

                if (null === $claims && null !== $text($config['claims_dir'])) {
                    $claims = new FileBlockClaims((string) $config['claims_dir']);
                }

                return new Api(
                    (string) $config['account'],
                    $text($config['rpc_url']),
                    $claims,
                    $config['payum.http_client'],
                    $config['httplug.message_factory'],
                    $text($config['rate_url']),
                    filter_var($config['tag_amounts'], FILTER_VALIDATE_BOOLEAN),
                );
            };
        }
    }
}
