<?php

declare(strict_types=1);

namespace PayumNano;

use function strtoupper;

/**
 * Keeps claims in memory, for tests and single-process scripts. Claims are lost when the process ends.
 */
final class InMemoryBlockClaims implements BlockClaims
{
    /**
     * @var array<string, string>
     */
    private array $claims = [];

    public function claim(string $blockHash, string $claimant): bool
    {
        $key = strtoupper($blockHash);

        if (! isset($this->claims[$key])) {
            $this->claims[$key] = $claimant;
        }

        return $this->claims[$key] === $claimant;
    }
}
