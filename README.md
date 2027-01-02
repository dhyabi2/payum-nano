# payum-nano

A [Payum](https://github.com/Payum/Payum) gateway for [Nano](https://nano.org) (XNO) payments. The customer sends
XNO straight to the merchant's account: there is no card, no sign-up and no fee, and a transfer settles in about a
second. The gateway only reads from a Nano node; it holds no keys and never sends funds.

This is the `1.x` line, for Payum 1 (`payum/core` `^1.7`), which is what Sylius and most PayumBundle applications
run. For Payum 2 (the handler API) use the `0.x` releases from the `main` branch.

```bash
composer require dhyabi2/payum-nano:^1.0
```

```php
<?php

use Payum\Core\PayumBuilder;
use PayumNano\FileBlockClaims;
use PayumNano\NanoGatewayFactory;

$payum = (new PayumBuilder())
    ->addDefaultStorages()
    ->addGatewayFactory('nano', static fn (array $config, $coreFactory) => new NanoGatewayFactory($config, $coreFactory))
    ->addGateway('nano', [
        'factory' => 'nano',
        'account' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3',
        'rpc_url' => 'https://your-node.example/rpc',            // optional
        'claims' => new FileBlockClaims('/var/lib/shop/nano-claims'), // required with an rpc_url
    ])
    ->getPayum()
;
```

With PayumBundle (Sylius, for example), register the factory:

```yaml
services:
    app.payum.nano_gateway_factory:
        class: Payum\Core\Bridge\Symfony\Builder\GatewayFactoryBuilder
        arguments: [PayumNano\NanoGatewayFactory]
        tags:
            - { name: payum.gateway_factory_builder, factory: nano }
```

`account` must be a valid `nano_` (or `xrb_`) address; its Blake2b checksum is verified.

## Amounts

A payment's currency code must be `XNO`, and its total amount is read in micro-XNO: one minor unit is 10^-6 XNO, so
1.5 XNO is a total amount of `1500000`. The gateway converts it to raw (1 XNO = 10^30 raw) with string arithmetic,
so nothing is lost to floating point. A payment in another currency, or above 2^128 - 1 raw, is marked failed with
the reason in `nano_error`.

## Capture and confirmation

Capturing a payment stores `amount_raw` and a `nano_uri` (`nano:<account>?amount=<raw>`, the URI format in the
[Nano docs](https://docs.nano.org/integration-guides/the-basics/#uri-and-qr-code-standards)) in its details, for
the customer's wallet or a QR code, and leaves the payment pending.

With an `rpc_url`, `Capture` and `Sync` ask the node (`receivable` RPC, confirmed blocks only) for a block sent to the
account and not yet received that carries exactly that amount. Once there is one, they mark the payment captured
and store the block hash in `nano_block`. Without an `rpc_url` the payment stays pending until your application
confirms it. `GetHumanStatus` reports new, pending, captured or failed from the `nano_status` detail.

The match is exact on purpose. With "at least", a payment left unpaid would take the next, larger transfer made for
someone else. An overpayment or an underpayment therefore stays pending, for you to settle by hand.

### One block, one payment

Every payment goes to the same account, and a Nano block carries no reference, so the amount is the reference:

- **Give every open payment a distinct amount**, for example by varying its last digits (the `nano_uri` carries the
  exact amount to the wallet). Two open payments with the same amount cannot be told apart: whichever is checked
  first gets the first matching block.
- The gateway claims each block for the payment it captures (`BlockClaims`) and skips a block another payment
  already holds, so one transfer can never capture two payments.
  - `FileBlockClaims` keeps one file per block, created atomically, in a directory you keep for as long as you keep
    payments.
  - For several servers, implement `BlockClaims` on your database.
  - `InMemoryBlockClaims` is for tests.
- A block the merchant's wallet has already received is no longer receivable, so let the gateway confirm a payment
  before the wallet receives it.

## Tests

```bash
composer install
vendor/bin/phpunit
```

## License

MIT, see [LICENSE](LICENSE). The code started as a pull request to Payum (Payum/Payum#1140); the maintainers asked
for it to live as a community package.
