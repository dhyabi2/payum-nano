<?php

declare(strict_types=1);

namespace PayumNano\Action;

use ArrayAccess;
use Payum\Core\Action\ActionInterface;
use Payum\Core\ApiAwareInterface;
use Payum\Core\ApiAwareTrait;
use Payum\Core\Bridge\Spl\ArrayObject;
use Payum\Core\Exception\RequestNotSupportedException;
use Payum\Core\Request\Sync;
use PayumNano\Api;
use PayumNano\NanoDetails;

/**
 * Asks the node again about a pending payment.
 *
 * @property Api $api
 */
final class SyncAction implements ActionInterface, ApiAwareInterface
{
    use ApiAwareTrait;

    public function __construct()
    {
        $this->apiClass = Api::class;
    }

    /**
     * @param Sync $request
     */
    public function execute($request): void
    {
        RequestNotSupportedException::assertSupports($this, $request);

        $details = ArrayObject::ensureArrayObject($request->getModel());

        if (
            $this->api->readsANode()
            && NanoDetails::STATUS_PENDING === $details[NanoDetails::STATUS]
            && null !== $block = $this->api->findReceivable((string) $details[NanoDetails::AMOUNT_RAW], (string) $details[NanoDetails::CLAIMANT])
        ) {
            $details[NanoDetails::STATUS] = NanoDetails::STATUS_CAPTURED;
            $details[NanoDetails::BLOCK] = $block;
        }
    }

    public function supports($request): bool
    {
        return $request instanceof Sync && $request->getModel() instanceof ArrayAccess;
    }
}
