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
use Payum\Core\Request\Capture;
use PayumNano\Api;
use PayumNano\NanoAmount;
use PayumNano\NanoDetails;
use function bin2hex;
use function is_string;
use function random_bytes;
use function sprintf;

/**
 * Stores the payment URI for the customer's wallet and, with a node, looks for the transfer.
 *
 * @property Api $api
 */
final class CaptureAction implements ActionInterface, ApiAwareInterface
{
    use ApiAwareTrait;

    public function __construct()
    {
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
    }

    public function supports($request): bool
    {
        return $request instanceof Capture && $request->getModel() instanceof ArrayAccess;
    }
}
