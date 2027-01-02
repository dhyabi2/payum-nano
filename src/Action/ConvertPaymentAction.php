<?php

declare(strict_types=1);

namespace PayumNano\Action;

use Payum\Core\Action\ActionInterface;
use Payum\Core\ApiAwareInterface;
use Payum\Core\ApiAwareTrait;
use Payum\Core\Bridge\Spl\ArrayObject;
use Payum\Core\Exception\InvalidArgumentException;
use Payum\Core\Exception\RequestNotSupportedException;
use Payum\Core\Model\PaymentInterface;
use Payum\Core\Request\Convert;
use Payum\ISO4217\ISO4217;
use PayumNano\Api;
use PayumNano\NanoAmount;
use PayumNano\NanoDetails;
use function preg_match;
use function random_int;
use function sprintf;

/**
 * Turns a payment's total into the raw amount kept in its details.
 *
 * An XNO total is taken as it is. A total in another currency is converted once, here, at the rate source's rate (only
 * when the gateway has a rate_url), and the rate is kept in the details. A payment that cannot be priced in XNO is
 * marked failed rather than converted.
 *
 * @property Api $api
 */
final class ConvertPaymentAction implements ActionInterface, ApiAwareInterface
{
    use ApiAwareTrait;

    public function __construct()
    {
        $this->apiClass = Api::class;
    }

    /**
     * @param Convert $request
     */
    public function execute($request): void
    {
        RequestNotSupportedException::assertSupports($this, $request);

        /** @var PaymentInterface $payment */
        $payment = $request->getSource();
        $details = ArrayObject::ensureArrayObject($payment->getDetails());
        $currency = (string) $payment->getCurrencyCode();
        $total = (string) $payment->getTotalAmount();

        try {
            if (NanoAmount::CURRENCY === $currency) {
                $microXno = $total;
            } elseif (! $this->api->convertsCurrencies()) {
                throw new InvalidArgumentException(sprintf('The Nano gateway takes payments in %s only, not %s; give it a rate_url to convert other currencies.', NanoAmount::CURRENCY, $currency));
            } else {
                $quote = $this->api->xnoPerUnit($currency);
                $microXno = (string) NanoAmount::fromFiat($total, $this->exponent($currency), $quote['rate']);

                $details[NanoDetails::FIAT_CURRENCY] = $currency;
                $details[NanoDetails::FIAT_AMOUNT] = $total;
                $details[NanoDetails::RATE] = $quote['rate'];
                $details[NanoDetails::RATE_DATE] = $quote['date'];
            }

            if ($this->api->tagsAmounts() && 1 === preg_match('/^[1-9][0-9]{0,14}$/D', $microXno)) {
                $microXno = (string) ((int) $microXno + random_int(1, 999));
            }

            $details[NanoDetails::AMOUNT_RAW] = NanoAmount::toRaw(NanoAmount::CURRENCY, $microXno);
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

    private function exponent(string $currency): int
    {
        try {
            return (int) (new ISO4217())->findByAlpha3($currency)->getExp();
        } catch (\Throwable) {
            throw new InvalidArgumentException(sprintf('%s is not a currency the Nano gateway can convert.', $currency));
        }
    }
}
