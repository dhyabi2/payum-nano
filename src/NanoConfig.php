<?php

declare(strict_types=1);

namespace PayumNano;

use Payum\Core\Config\GatewayConfig;
use Payum\Core\Exception\InvalidArgumentException;
use function sprintf;

final class NanoConfig implements GatewayConfig
{
    /**
     * @param string $account the merchant's nano_ address, which every payment is sent to
     * @param string|null $rpcUrl a Nano node's RPC endpoint, asked whether a payment has arrived. Without one,
     *                            a captured payment stays pending until the application confirms it
     * @param BlockClaims|null $claims where the gateway records which payment each block was used for. Required
     *                                 with an rpcUrl, so one transfer can never capture two payments
     */
    public function __construct(
        public readonly string $account,
        public readonly ?string $rpcUrl = null,
        public readonly ?BlockClaims $claims = null,
    ) {
        if (! NanoAddress::isValid($account)) {
            throw new InvalidArgumentException(sprintf('%s is not a valid Nano address.', $account));
        }

        if (null !== $rpcUrl && null === $claims) {
            throw new InvalidArgumentException('A Nano gateway that reads a node needs a BlockClaims store, such as FileBlockClaims, so that one block cannot capture two payments.');
        }
    }

    public function getGatewayClass(): string
    {
        return NanoGateway::class;
    }
}
