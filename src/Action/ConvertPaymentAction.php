<?php

declare(strict_types=1);

namespace PayumNano\Action;

use Payum\Core\Action\ActionInterface;
use Payum\Core\Bridge\Spl\ArrayObject;
use Payum\Core\Exception\InvalidArgumentException;
use Payum\Core\Exception\RequestNotSupportedException;
use Payum\Core\Model\PaymentInterface;
use Payum\Core\Request\Convert;
use PayumNano\NanoAmount;
use PayumNano\NanoDetails;

/**
 * Turns a payment's XNO total into the raw amount kept in its details. A payment in another currency, or with an
 * amount an account cannot hold, is marked failed rather than converted.
 */
final class ConvertPaymentAction implements ActionInterface
{
    /**
     * @param Convert $request
     */
    public function execute($request): void
    {
        RequestNotSupportedException::assertSupports($this, $request);

        /** @var PaymentInterface $payment */
        $payment = $request->getSource();
        $details = ArrayObject::ensureArrayObject($payment->getDetails());

        try {
            $details[NanoDetails::AMOUNT_RAW] = NanoAmount::toRaw((string) $payment->getCurrencyCode(), (string) $payment->getTotalAmount());
        } catch (InvalidArgumentException $e) {
            $details[NanoDetails::STATUS] = NanoDetails::STATUS_FAILED;
            $details[NanoDetails::ERROR] = $e->getMessage();
        }

        $request->setResult((array) $details);
    }

    public function supports($request): bool
    {
        return $request instanceof Convert
            && $request->getSource() instanceof PaymentInterface
            && 'array' === $request->getTo();
    }
}
