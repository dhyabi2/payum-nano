<?php

declare(strict_types=1);

namespace PayumNano\Action;

use ArrayAccess;
use Payum\Core\Action\ActionInterface;
use Payum\Core\ApiAwareInterface;
use Payum\Core\ApiAwareTrait;
use Payum\Core\Bridge\Spl\ArrayObject;
use Payum\Core\Exception\LogicException;
use Payum\Core\Exception\RequestNotSupportedException;
use Payum\Core\GatewayAwareInterface;
use Payum\Core\GatewayAwareTrait;
use Payum\Core\Reply\HttpResponse;
use Payum\Core\Request\Capture;
use Payum\Core\Request\RenderTemplate;
use PayumNano\Api;
use PayumNano\NanoAmount;
use PayumNano\NanoDetails;
use PayumNano\PaymentQr;
use function bin2hex;
use function is_string;
use function max;
use function random_bytes;
use function sprintf;

/**
 * Stores the payment URI for the customer's wallet and, with a node, looks for the transfer.
 *
 * When the capture comes from a web request (it carries a token) and the gateway reads a node, a payment that is still
 * unpaid answers with a page showing the account, the amount, the nano: link and a QR code. The page reloads itself,
 * which runs this capture again, until the transfer is there.
 *
 * @property Api $api
 */
final class CaptureAction implements ActionInterface, ApiAwareInterface, GatewayAwareInterface
{
    use ApiAwareTrait;
    use GatewayAwareTrait;

    /**
     * @param string|null $template the Twig template of the payment page, or null to never show one
     * @param int $refreshSeconds how often the payment page asks again
     */
    public function __construct(
        private readonly ?string $template = '@PayumNano/pay.html.twig',
        private readonly int $refreshSeconds = 5,
    ) {
        $this->apiClass = Api::class;
    }

    /**
     * @param Capture $request
     */
    public function execute($request): void
    {
        RequestNotSupportedException::assertSupports($this, $request);

        $details = ArrayObject::ensureArrayObject($request->getModel());

        if (NanoDetails::STATUS_CAPTURED === $details[NanoDetails::STATUS] || NanoDetails::STATUS_FAILED === $details[NanoDetails::STATUS]) {
            return;
        }

        $raw = $details[NanoDetails::AMOUNT_RAW];

        if (! is_string($raw) || 1 !== NanoAmount::compare($raw, '0')) {
            throw new LogicException('A Nano payment needs an amount_raw in its details; capture a payment with an XNO total, or set it yourself.');
        }

        $details[NanoDetails::ACCOUNT] = $this->api->account();
        $details[NanoDetails::URI] = sprintf('nano:%s?amount=%s', $this->api->account(), $raw);
        $details[NanoDetails::CLAIMANT] ??= bin2hex(random_bytes(16));

        if ($this->api->readsANode() && null !== $block = $this->api->findReceivable($raw, (string) $details[NanoDetails::CLAIMANT])) {
            $details[NanoDetails::STATUS] = NanoDetails::STATUS_CAPTURED;
            $details[NanoDetails::BLOCK] = $block;

            return;
        }

        $details[NanoDetails::STATUS] = NanoDetails::STATUS_PENDING;

        // Without a node nobody would ever end the waiting, so the page is only for gateways that can see the transfer.
        if (null === $this->template || null === $request->getToken() || ! $this->api->readsANode()) {
            return;
        }

        $this->gateway->execute($page = new RenderTemplate($this->template, [
            'account' => $this->api->account(),
            'amount_raw' => $raw,
            'amount_xno' => NanoAmount::rawToXno($raw),
            'uri' => $details[NanoDetails::URI],
            'qr' => PaymentQr::svg((string) $details[NanoDetails::URI]),
            'refresh' => max(1, $this->refreshSeconds),
        ]));

        throw new HttpResponse($page->getResult());
    }

    public function supports($request): bool
    {
        return $request instanceof Capture && $request->getModel() instanceof ArrayAccess;
    }
}
