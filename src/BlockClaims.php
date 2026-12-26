<?php

declare(strict_types=1);

namespace PayumNano;

/**
 * Remembers which payment each receivable block was used for, so one block can never capture two payments.
 *
 * Every payment goes to the same account, and a Nano block carries no reference, so without this record a single
 * transfer would satisfy every pending payment of the same (or a smaller) amount.
 */
interface BlockClaims
{
    /**
     * Claims $blockHash for $claimant. Returns true when the block is now held by $claimant (just now, or by an
     * earlier call with the same claimant), false when another claimant already holds it.
     *
     * The check and the write must be one atomic step: two processes claiming the same block at the same time must
     * not both succeed.
     */
    public function claim(string $blockHash, string $claimant): bool;
}
