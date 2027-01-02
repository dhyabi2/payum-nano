<?php

declare(strict_types=1);

use Payum\Core\Request\GetHumanStatus;

/** @var Payum\Core\Payum $payum */
$payum = require __DIR__ . '/config.php';

$token = $payum->getHttpRequestVerifier()->verify($_REQUEST);
$gateway = $payum->getGateway($token->getGatewayName());

$gateway->execute($status = new GetHumanStatus($token));
$payment = $status->getFirstModel();

header('Content-Type: application/json');
echo json_encode([
    'status' => $status->getValue(),
    'order' => [
        'total_amount' => $payment->getTotalAmount(),
        'currency_code' => $payment->getCurrencyCode(),
    ],
    'details' => $payment->getDetails(),
], JSON_PRETTY_PRINT);
