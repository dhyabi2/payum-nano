<?php

declare(strict_types=1);

namespace PayumNano;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use function class_exists;
use function preg_replace;

/**
 * Draws a payment URI as a QR code, when bacon/bacon-qr-code is installed.
 */
final class PaymentQr
{
    /**
     * An inline <svg> element, or null when the QR library is not there.
     */
    public static function svg(string $uri, int $size = 240): ?string
    {
        if (! class_exists(Writer::class) || ! class_exists(SvgImageBackEnd::class)) {
            return null;
        }

        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd())))->writeString($uri);

        return (string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
    }
}
