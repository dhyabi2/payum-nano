<?php

declare(strict_types=1);

use Payum\Core\Reply\HttpRedirect;
use Payum\Core\Reply\HttpResponse;
use Payum\Core\Request\Capture;

/** @var Payum\Core\Payum $payum */
$payum = require __DIR__ . '/config.php';

$token = $payum->getHttpRequestVerifier()->verify($_REQUEST);
$gateway = $payum->getGateway($token->getGatewayName());

if ($reply = $gateway->execute(new Capture($token), true)) {
    if ($reply instanceof HttpRedirect) {
        header('Location: ' . $reply->getUrl());
        exit;
    }

    if ($reply instanceof HttpResponse) {
        // The payment page. It reloads this URL until the transfer has arrived.
        http_response_code($reply->getStatusCode());
        echo $reply->getContent();
        exit;
    }

    throw new LogicException('Unsupported reply', 0, $reply);
}

$payum->getHttpRequestVerifier()->invalidate($token);

header('Location: ' . $token->getAfterUrl());
