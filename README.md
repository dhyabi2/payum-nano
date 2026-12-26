# payum-nano

A [Payum](https://github.com/Payum/Payum) gateway for [Nano](https://nano.org) (XNO) payments. The customer sends
XNO straight to the merchant's account: there is no card, no sign-up and no fee, and a transfer settles in about a
second. The gateway only reads from a Nano node; it holds no keys and never sends funds.

It is written for Payum 2 (`payum/core` `2.x`, the handler API).

```bash
composer require dhyabi2/payum-nano:dev-main
```

```php
<?php

use Payum\Core\PayumBuilder;
use PayumNano\FileBlockClaims;
use PayumNano\NanoConfig;

$payum = (new PayumBuilder())
    ->addDefaultStorages()
    ->registerGateway('nano', new NanoConfig(
        account: 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3',
        rpcUrl: 'https://your-node.example/rpc',         // optional
        claims: new FileBlockClaims('/var/lib/shop/nano-claims'), // required with an rpcUrl
    ))
    ->getPayum()
;
```

`account` must be a valid `nano_` (or `xrb_`) address; its Blake2b checksum is verified.

## Amounts

A payment's currency must be `XNO`, and its total amount is read in micro-XNO: one minor unit is 10^-6 XNO, so
1.5 XNO is a total amount of `1500000`. The gateway converts it to raw (1 XNO = 10^30 raw) with string arithmetic,
so nothing is lost to floating point, and refuses amounts above 2^128 - 1 raw.

## Capture and confirmation

Capturing a payment stores `amount_raw` and a `nano_uri` (`nano:<account>?amount=<raw>`, the URI format in the
[Nano docs](https://docs.nano.org/integration-guides/the-basics/#uri-and-qr-code-standards)) in its details, for
the customer's wallet or a QR code, and leaves the payment pending.

With an `rpcUrl`, capture and sync ask the node (`receivable` RPC) for a block of at least that amount sent to the
account and not yet received, and mark the payment captured, with the block hash as its transaction id, once there
is one. Without an `rpcUrl` the payment stays pending until your application confirms it.

### One block, one payment

Every payment goes to the same account and a Nano block carries no reference, so a single transfer would match
every pending payment of the same or a smaller amount. The gateway therefore claims each block for the payment it
captures (`BlockClaims`), and a block already claimed by another payment is skipped. `FileBlockClaims` keeps one
file per block, created atomically, in a directory you keep for as long as you keep payments; implement
`BlockClaims` on your database for several servers. `InMemoryBlockClaims` is for tests.

Two customers paying the same amount at the same time can still have their blocks swapped (each block is claimed
by whichever payment is checked first), and a block the merchant's wallet has already received is no longer
receivable. Give each payment a distinct amount, and let the gateway confirm a payment before the wallet receives
it, when that matters.

## Tests

```bash
composer install
vendor/bin/phpunit
```

## License

MIT, see [LICENSE](LICENSE). The code started as a pull request to Payum (Payum/Payum#1140); the maintainers asked
for it to live as a community package.
