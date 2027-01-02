<?php

declare(strict_types=1);

namespace PayumNano\Action;

use ArrayAccess;
use Payum\Core\Action\ActionInterface;
use Payum\Core\Bridge\Spl\ArrayObject;
use Payum\Core\Exception\RequestNotSupportedException;
use Payum\Core\Request\GetStatusInterface;
use PayumNano\NanoDetails;

final class StatusAction implements ActionInterface
{
    /**
     * @param GetStatusInterface $request
     */
    public function execute($request): void
    {
        RequestNotSupportedException::assertSupports($this, $request);

        $details = ArrayObject::ensureArrayObject($request->getModel());

        match ($details[NanoDetails::STATUS]) {
            null => $request->markNew(),
            NanoDetails::STATUS_PENDING => $request->markPending(),
            NanoDetails::STATUS_CAPTURED => $request->markCaptured(),
            NanoDetails::STATUS_FAILED => $request->markFailed(),
            default => $request->markUnknown(),
        };
    }

    public function supports($request): bool
    {
        return $request instanceof GetStatusInterface && $request->getModel() instanceof ArrayAccess;
    }
}
