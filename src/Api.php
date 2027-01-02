<?php

declare(strict_types=1);

namespace PayumNano;

use Http\Message\MessageFactory;
use Payum\Core\Exception\Http\HttpException;
use Payum\Core\Exception\InvalidArgumentException;
use Payum\Core\Exception\LogicException;
use Payum\Core\Exception\RuntimeException;
use Payum\Core\HttpClientInterface;
use function is_array;
use function is_finite;
use function is_float;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;
use function preg_match;
use function sprintf;
use function str_replace;
use function strtolower;
use const JSON_THROW_ON_ERROR;

/**
 * The gateway's settings, and its reader for a Nano node's JSON RPC. It never signs or sends anything.
 */
final class Api
{
    /**
     * @param string $account the merchant's nano_ address, which every payment is sent to
     * @param string|null $rpcUrl a Nano node's RPC endpoint, asked whether a payment has arrived. Without one,
     *                            a captured payment stays pending until the application confirms it
     * @param BlockClaims|null $claims where the gateway records which payment each block was used for. Required
     *                                 with an rpcUrl, so one transfer can never capture two payments
     * @param string|null $rateUrl where to read how many XNO one unit of another currency buys, with {currency}
     *                             standing for the lower-case currency code. Without one, only XNO payments are taken
     * @param bool $tagAmounts add a random 1 to 999 micro-XNO to every amount, so two open payments of the same
     *                         price can be told apart by what was sent
     */
    public function __construct(
        private readonly string $account,
        private readonly ?string $rpcUrl,
        private readonly ?BlockClaims $claims,
        private readonly HttpClientInterface $client,
        private readonly MessageFactory $messageFactory,
        private readonly ?string $rateUrl = null,
        private readonly bool $tagAmounts = false,
    ) {
        if (! NanoAddress::isValid($account)) {
            throw new InvalidArgumentException(sprintf('%s is not a valid Nano address.', $account));
        }

        if (null !== $rpcUrl && null === $claims) {
            throw new InvalidArgumentException('A Nano gateway that reads a node needs a BlockClaims store, such as FileBlockClaims, so that one block cannot capture two payments.');
        }
    }

    public function account(): string
    {
        return $this->account;
    }

    public function readsANode(): bool
    {
        return null !== $this->rpcUrl;
    }

    public function convertsCurrencies(): bool
    {
        return null !== $this->rateUrl;
    }

    public function tagsAmounts(): bool
    {
        return $this->tagAmounts;
    }

    /**
     * How many XNO one unit of $currency buys, as the rate source states it, with the date of that rate if it gives one.
     * The answer must look like {"date": "2027-01-02", "eur": {"xno": 5.39}} (the shape of fawazahmed0/exchange-api).
     *
     * @return array{rate: float, date: string|null}
     */
    public function xnoPerUnit(string $currency): array
    {
        if (null === $this->rateUrl) {
            throw new LogicException('The Nano gateway has no rate_url to convert another currency with.');
        }

        $code = strtolower($currency);

        if (1 !== preg_match('/^[a-z]{3,5}$/D', $code)) {
            throw new InvalidArgumentException(sprintf('%s is not a currency code.', $currency));
        }

        $request = $this->messageFactory->createRequest('GET', str_replace('{currency}', $code, $this->rateUrl));
        $response = $this->client->send($request);

        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            throw HttpException::factory($request, $response);
        }

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $rate = is_array($body) && is_array($body[$code] ?? null) ? ($body[$code]['xno'] ?? null) : null;

        if ((! is_int($rate) && ! is_float($rate)) || ! is_finite((float) $rate) || $rate <= 0) {
            throw new RuntimeException(sprintf('The rate source gave no XNO rate for %s.', $currency));
        }

        return [
            'rate' => (float) $rate,
            'date' => is_string($body['date'] ?? null) ? $body['date'] : null,
        ];
    }

    /**
     * The hash of a confirmed block sent to the merchant's account and not yet received, carrying exactly $amountRaw and
     * not claimed by another payment, or null when there is none. The block returned is claimed for $claimant.
     */
    public function findReceivable(string $amountRaw, string $claimant): ?string
    {
        $claims = $this->claims ?? throw new LogicException('The Nano gateway has no BlockClaims store.');

        $response = $this->call([
            'action' => 'receivable',
            'account' => $this->account,
            'threshold' => $amountRaw,
            // No "count": the node then returns every block, so a backlog of other payments cannot hide this one.
            'include_only_confirmed' => 'true',
        ]);

        // A node answers an empty result with "" rather than {}.
        $blocks = $response['blocks'] ?? null;

        if (! is_array($blocks)) {
            return null;
        }

        foreach ($blocks as $hash => $amount) {
            // Exactly the amount: with "at least", a payment left unpaid would take the next, larger transfer made for
            // someone else. An over- or underpayment stays pending, for the merchant to settle by hand.
            if (is_string($amount) && 0 === NanoAmount::compare($amount, $amountRaw) && $claims->claim((string) $hash, $claimant)) {
                return (string) $hash;
            }
        }

        return null;
    }

    /**
     * @param array<string, string> $payload
     * @return array<string, mixed>
     */
    private function call(array $payload): array
    {
        if (null === $this->rpcUrl) {
            throw new LogicException('The Nano gateway has no rpc_url to ask.');
        }

        $request = $this->messageFactory->createRequest(
            'POST',
            $this->rpcUrl,
            ['Content-Type' => 'application/json'],
            json_encode($payload, JSON_THROW_ON_ERROR),
        );

        $response = $this->client->send($request);

        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            throw HttpException::factory($request, $response);
        }

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($body)) {
            throw new RuntimeException('The Nano node answered with something other than a JSON object.');
        }

        if (isset($body['error'])) {
            throw new RuntimeException('The Nano node answered with an error: ' . (is_string($body['error']) ? $body['error'] : 'unknown'));
        }

        return $body;
    }
}
