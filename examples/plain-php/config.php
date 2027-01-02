<?php

declare(strict_types=1);

// A complete Payum 1 site in four files. Run it with:
//   NANO_ACCOUNT=nano_... php -S localhost:8000 -t examples/plain-php
// and open http://localhost:8000/prepare.php

use Payum\Core\PayumBuilder;
use PayumNano\NanoGatewayFactory;

require __DIR__ . '/../../vendor/autoload.php';

$claims = sys_get_temp_dir() . '/payum-nano-example-claims';
is_dir($claims) || mkdir($claims, 0700, true);

return (new PayumBuilder())
    ->addDefaultStorages()
    ->addGatewayFactory('nano', static fn (array $config, $coreFactory) => new NanoGatewayFactory($config, $coreFactory))
    ->addGateway('nano', [
        'factory' => 'nano',
        // Your own account. Payments go straight to it; this site never holds a key.
        'account' => getenv('NANO_ACCOUNT') ?: 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3',
        'rpc_url' => getenv('NANO_RPC_URL') ?: 'https://rainstorm.city/api',
        'claims_dir' => $claims,
        'rate_url' => getenv('NANO_RATE_URL') ?: 'https://latest.currency-api.pages.dev/v1/currencies/{currency}.min.json',
        'tag_amounts' => true,
    ])
    ->getPayum()
;
