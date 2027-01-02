<?php

declare(strict_types=1);

namespace PayumNano;

/**
 * The keys this gateway keeps in a payment's details, and the values of its status key.
 */
final class NanoDetails
{
    public const ACCOUNT = 'nano_account';

    public const AMOUNT_RAW = 'amount_raw';

    public const URI = 'nano_uri';

    public const BLOCK = 'nano_block';

    /**
     * A random id given to the payment at its first capture; the blocks it is paid with are claimed under it.
     */
    public const CLAIMANT = 'nano_claimant';

    public const STATUS = 'nano_status';

    public const STATUS_PENDING = 'pending';

    public const STATUS_CAPTURED = 'captured';

    public const STATUS_FAILED = 'failed';

    public const ERROR = 'nano_error';

    /**
     * Set when the payment was priced in another currency: what it was, and the rate it was converted at.
     */
    public const FIAT_CURRENCY = 'nano_fiat_currency';

    public const FIAT_AMOUNT = 'nano_fiat_amount';

    public const RATE = 'nano_xno_per_unit';

    public const RATE_DATE = 'nano_rate_date';
}
