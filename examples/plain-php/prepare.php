<?php

declare(strict_types=1);

use Payum\Core\Model\Payment;

/** @var Payum\Core\Payum $payum */
$payum = require __DIR__ . '/config.php';

$storage = $payum->getStorage(Payment::class);

/** @var Payment $payment */
$payment = $storage->create();
$payment->setNumber(uniqid());
$payment->setCurrencyCode($_GET['currency'] ?? 'EUR');
$payment->setTotalAmount((int) ($_GET['amount'] ?? 100)); // 1.00 EUR
$payment->setDescription('An example order');
$storage->update($payment);

$token = $payum->getTokenFactory()->createCaptureToken('nano', $payment, 'done.php');

header('Location: ' . $token->getTargetUrl());
