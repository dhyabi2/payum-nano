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
        // or, where options are plain text (a shop's admin form): 'claims_dir' => '/var/lib/shop/nano-claims',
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

A payment in `XNO` has its total read in micro-XNO: one minor unit is 10^-6 XNO, so 1.5 XNO is a total amount of
`1500000`. The gateway converts it to raw (1 XNO = 10^30 raw) with string arithmetic, so nothing is lost to floating
point. A payment above 2^128 - 1 raw is marked failed with the reason in `nano_error`.

### Shops that price in another currency

Most shops price in EUR or USD. Give the gateway a `rate_url` and it converts such a payment to XNO once, when the
payment is first captured:

```php
'rate_url' => 'https://latest.currency-api.pages.dev/v1/currencies/{currency}.min.json',
```

`{currency}` becomes the payment's lower-case currency code. The answer must look like
`{"date": "2027-01-02", "eur": {"xno": 5.39}}`, the shape of
[fawazahmed0/exchange-api](https://github.com/fawazahmed0/exchange-api) (a free daily rate; point it at your own
source for a fresher one). The total is read in the currency's own minor units (cents for EUR, whole yen for JPY),
multiplied by the rate and rounded half up to a micro-XNO.

The payment's details keep what it was converted from: `nano_fiat_currency`, `nano_fiat_amount`,
`nano_xno_per_unit` and `nano_rate_date`. The amount is fixed from then on, so expire unpaid payments in your
application rather than let an old quote stand for days. Without a `rate_url`, a payment in another currency is
marked failed. If the rate source cannot be read or has no XNO rate, capture throws and the payment stays new.

### Distinct amounts

With `'tag_amounts' => true` the gateway adds a random 1 to 999 micro-XNO (under a thousandth of an XNO) to every
amount, so two open payments of the same price ask for different amounts. See "One block, one payment" below for
why that matters.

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

### The payment page

When a capture comes from a web request (Payum's capture controller, so it carries a token) and the gateway has an
`rpc_url`, an unpaid payment answers with a page: the amount in XNO, the account, an "Open in a Nano wallet" link
with the `nano:` URI, and a QR code of it if `bacon/bacon-qr-code` is installed. The page reloads every 5 seconds,
which runs the capture again; once the transfer is there, the capture returns and Payum sends the customer on to
your "done" URL.

- Use your own page with `'payum.template.pay' => '@YourBundle/nano.html.twig'`. It gets `account`, `amount_xno`,
  `amount_raw`, `uri`, `qr` (an inline `<svg>` or null) and `refresh`.
- Set `'payum.template.pay' => ''` for no page: the capture then just leaves the payment pending.
- Without an `rpc_url` there is no page either, since nothing would end the waiting.

### One block, one payment

Every payment goes to the same account, and a Nano block carries no reference, so the amount is the reference:

- **Give every open payment a distinct amount**: turn on `tag_amounts`, or vary the last digits yourself (the
  `nano_uri` carries the exact amount to the wallet). Two open payments with the same amount cannot be told apart: whichever is checked
  first gets the first matching block.
- The gateway claims each block for the payment it captures (`BlockClaims`) and skips a block another payment
  already holds, so one transfer can never capture two payments.
  - `FileBlockClaims` keeps one file per block, created atomically, in a directory you keep for as long as you keep
    payments.
  - For several servers, implement `BlockClaims` on your database.
  - `InMemoryBlockClaims` is for tests.
- A block the merchant's wallet has already received is no longer receivable, so let the gateway confirm a payment
  before the wallet receives it.

## A site to try it on

`examples/plain-php` is a complete Payum site in four files (`config.php`, `prepare.php`, `capture.php`, `done.php`):

```bash
composer install
NANO_ACCOUNT=nano_your_account php -S localhost:8000 -t examples/plain-php
```

Open `http://localhost:8000/prepare.php` for a 1.00 EUR order (`?amount=250&currency=USD` for another). You get the
payment page; send the amount from a wallet and the page moves on to `done.php`, which prints the payment.

## Tests

```bash
composer install
vendor/bin/phpunit
```

## License

MIT, see [LICENSE](LICENSE). The code started as a pull request to Payum (Payum/Payum#1140); the maintainers asked
for it to live as a community package.
