<?php

declare(strict_types=1);

namespace PayumNano\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Payum\Core\Exception\InvalidArgumentException;
use Payum\Core\Exception\LogicException;
use Payum\Core\GatewayInterface;
use Payum\Core\HttpClientInterface;
use Payum\Core\Model\Payment;
use Payum\Core\Request\Capture;
use Payum\Core\Request\GetHumanStatus;
use Payum\Core\Request\Sync;
use PayumNano\BlockClaims;
use PayumNano\InMemoryBlockClaims;
use PayumNano\NanoDetails;
use PayumNano\NanoGatewayFactory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use function array_shift;
use function json_decode;
use function uniqid;

final class NanoGatewayTest extends TestCase
{
    private const ACCOUNT = NanoAddressTest::VALID;

    private const RPC_URL = 'https://node.example/rpc';

    private const BLOCK = '000D1BAEC8EC208142C99059B393051BAC8380F9B5A2E6B2489A277D81789F3F';

    public function testFactoryShouldNameTheGateway(): void
    {
        $config = (new NanoGatewayFactory())->createConfig();

        $this->assertSame('nano', $config['payum.factory_name']);
        $this->assertSame('Nano', $config['payum.factory_title']);
        $this->assertSame(['account' => '', 'rpc_url' => null, 'claims' => null], $config['payum.default_options']);
        $this->assertSame(['account'], $config['payum.required_options']);
    }

    public function testFactoryShouldRefuseAMissingAccount(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('account');

        (new NanoGatewayFactory())->create();
    }

    public function testFactoryShouldRefuseAnInvalidAccount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new NanoGatewayFactory())->create(['account' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr4']);
    }

    public function testFactoryShouldRefuseANodeWithoutAClaimStore(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('BlockClaims');

        (new NanoGatewayFactory())->create(['account' => self::ACCOUNT, 'rpc_url' => self::RPC_URL]);
    }

    public function testCaptureWithoutANodeShouldLeaveThePaymentPendingWithAPaymentUri(): void
    {
        $gateway = $this->gateway();
        $payment = $this->payment(1500000);

        $gateway->execute(new Capture($payment));

        $details = $payment->getDetails();
        $this->assertSame('1500000000000000000000000000000', $details[NanoDetails::AMOUNT_RAW]);
        $this->assertSame(self::ACCOUNT, $details[NanoDetails::ACCOUNT]);
        $this->assertSame('nano:' . self::ACCOUNT . '?amount=1500000000000000000000000000000', $details[NanoDetails::URI]);
        $this->assertSame(NanoDetails::STATUS_PENDING, $details[NanoDetails::STATUS]);
        $this->assertTrue($this->status($gateway, $payment)->isPending());
    }

    public function testANewPaymentShouldHaveTheStatusNew(): void
    {
        $this->assertTrue($this->status($this->gateway(), $this->payment(1500000))->isNew());
    }

    public function testCaptureShouldFailAPaymentInAnotherCurrency(): void
    {
        $gateway = $this->gateway();
        $payment = $this->payment(100, 'EUR');

        $gateway->execute(new Capture($payment));

        $this->assertTrue($this->status($gateway, $payment)->isFailed());
        $this->assertArrayNotHasKey(NanoDetails::URI, $payment->getDetails());
        $this->assertStringContainsString('XNO only, not EUR', $payment->getDetails()[NanoDetails::ERROR]);
    }

    public function testCaptureShouldFailAnAmountAboveWhatAnAccountCanHold(): void
    {
        $gateway = $this->gateway();
        $payment = $this->payment(340282366920939);

        $gateway->execute(new Capture($payment));

        $this->assertTrue($this->status($gateway, $payment)->isFailed());
    }

    public function testCaptureOfBareDetailsShouldNeedARawAmount(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('amount_raw');

        $this->gateway()->execute(new Capture(new \ArrayObject()));
    }

    // The node is mocked: these tests show how the gateway reads a node's answer, not how a real node answers.
    public function testCaptureShouldCaptureWhenTheNodeHoldsAReceivableBlockOfExactlyTheAmount(): void
    {
        $node = new FakeNode(['{"blocks":{"' . self::BLOCK . '":"1500000000000000000000000000000"}}']);
        $gateway = $this->gateway($node);
        $payment = $this->payment(1500000);

        $gateway->execute(new Capture($payment));

        $this->assertTrue($this->status($gateway, $payment)->isCaptured());
        $this->assertSame(self::BLOCK, $payment->getDetails()[NanoDetails::BLOCK]);

        $request = $node->requests[0];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame(self::RPC_URL, (string) $request->getUri());
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame([
            'action' => 'receivable',
            'account' => self::ACCOUNT,
            'threshold' => '1500000000000000000000000000000',
            'include_only_confirmed' => 'true',
        ], json_decode((string) $request->getBody(), true));
    }

    public function testCaptureShouldStayPendingWhenTheReceivableBlockIsShort(): void
    {
        $gateway = $this->gateway(new FakeNode(['{"blocks":{"' . self::BLOCK . '":"1499999999999999999999999999999"}}']));
        $payment = $this->payment(1500000);

        $gateway->execute(new Capture($payment));

        $this->assertTrue($this->status($gateway, $payment)->isPending());
    }

    public function testAnUnpaidCheaperPaymentShouldNeverTakeALargerTransfer(): void
    {
        // The node holds one 2 XNO block, sent for someone else's 2 XNO payment, and one 1 raw over 1.5 XNO.
        $answer = '{"blocks":{"AAAA":"2000000000000000000000000000000","BBBB":"1500000000000000000000000000001"}}';
        $gateway = $this->gateway(new FakeNode([$answer, $answer]));
        $cheaper = $this->payment(1500000);
        $dearer = $this->payment(2000000);

        $gateway->execute(new Capture($cheaper));
        $gateway->execute(new Capture($dearer));

        $this->assertTrue($this->status($gateway, $cheaper)->isPending());
        $this->assertSame('AAAA', $dearer->getDetails()[NanoDetails::BLOCK]);
    }

    public function testCaptureShouldStayPendingWhenNothingIsReceivable(): void
    {
        $gateway = $this->gateway(new FakeNode(['{"blocks":""}']));
        $payment = $this->payment(1500000);

        $gateway->execute(new Capture($payment));

        $this->assertSame(NanoDetails::STATUS_PENDING, $payment->getDetails()[NanoDetails::STATUS]);
    }

    public function testSyncShouldCaptureAPendingPaymentOnceTheNodeHoldsTheAmount(): void
    {
        $gateway = $this->gateway(new FakeNode(['{"blocks":""}', '{"blocks":{"ABC":"1500000000000000000000000000000"}}']));
        $payment = $this->payment(1500000);

        $gateway->execute(new Capture($payment));
        $this->assertTrue($this->status($gateway, $payment)->isPending());

        $gateway->execute(new Sync($payment));

        $this->assertTrue($this->status($gateway, $payment)->isCaptured());
        $this->assertSame('ABC', $payment->getDetails()[NanoDetails::BLOCK]);
    }

    public function testASecondCaptureShouldAskTheNodeAgainAndKeepTheSameClaimant(): void
    {
        $gateway = $this->gateway(new FakeNode(['{"blocks":""}', '{"blocks":{"ABC":"1500000000000000000000000000000"}}']));
        $payment = $this->payment(1500000);

        $gateway->execute(new Capture($payment));
        $claimant = $payment->getDetails()[NanoDetails::CLAIMANT];
        $gateway->execute(new Capture($payment));

        $this->assertSame($claimant, $payment->getDetails()[NanoDetails::CLAIMANT]);
        $this->assertTrue($this->status($gateway, $payment)->isCaptured());
    }

    public function testACapturedPaymentShouldNotAskTheNodeAgain(): void
    {
        $node = new FakeNode(['{"blocks":{"ABC":"1500000000000000000000000000000"}}']);
        $gateway = $this->gateway($node);
        $payment = $this->payment(1500000);

        $gateway->execute(new Capture($payment));
        $gateway->execute(new Capture($payment));
        $gateway->execute(new Sync($payment));

        $this->assertCount(1, $node->requests);
        $this->assertSame('ABC', $payment->getDetails()[NanoDetails::BLOCK]);
    }

    public function testOneBlockShouldNeverCaptureTwoPayments(): void
    {
        $answer = '{"blocks":{"' . self::BLOCK . '":"1500000000000000000000000000000"}}';
        $gateway = $this->gateway(new FakeNode([$answer, $answer, $answer]));
        $first = $this->payment(1500000);
        $second = $this->payment(1500000);

        $gateway->execute(new Capture($first));
        $this->assertTrue($this->status($gateway, $first)->isCaptured());

        // The same block is still receivable (the merchant's wallet has not pocketed it yet), but it paid for $first.
        $gateway->execute(new Capture($second));
        $this->assertTrue($this->status($gateway, $second)->isPending());
        $gateway->execute(new Sync($second));
        $this->assertTrue($this->status($gateway, $second)->isPending());
        $this->assertArrayNotHasKey(NanoDetails::BLOCK, $second->getDetails());
    }

    public function testASecondPaymentShouldTakeTheNextUnclaimedBlock(): void
    {
        $answer = '{"blocks":{"AAAA":"1500000000000000000000000000000","BBBB":"1500000000000000000000000000000"}}';
        $gateway = $this->gateway(new FakeNode([$answer, $answer]));
        $first = $this->payment(1500000);
        $second = $this->payment(1500000);

        $gateway->execute(new Capture($first));
        $gateway->execute(new Capture($second));

        $this->assertSame('AAAA', $first->getDetails()[NanoDetails::BLOCK]);
        $this->assertSame('BBBB', $second->getDetails()[NanoDetails::BLOCK]);
    }

    public function testANodeErrorShouldNotCaptureThePayment(): void
    {
        $gateway = $this->gateway(new FakeNode(['{"error":"Account not found"}']));
        $payment = $this->payment(1500000);

        try {
            $gateway->execute(new Capture($payment));
            $this->fail('A node error should surface.');
        } catch (\Payum\Core\Exception\RuntimeException $e) {
            $this->assertStringContainsString('Account not found', $e->getMessage());
        }

        $this->assertArrayNotHasKey(NanoDetails::BLOCK, $payment->getDetails());
        $this->assertNotSame(NanoDetails::STATUS_CAPTURED, $payment->getDetails()[NanoDetails::STATUS] ?? null);
    }

    private function gateway(?FakeNode $node = null, ?BlockClaims $claims = null): GatewayInterface
    {
        $config = ['account' => self::ACCOUNT];

        if ($node instanceof FakeNode) {
            $config['rpc_url'] = self::RPC_URL;
            $config['claims'] = $claims ?? new InMemoryBlockClaims();
            $config['payum.http_client'] = $node;
        }

        return (new NanoGatewayFactory())->create($config);
    }

    private function status(GatewayInterface $gateway, Payment $payment): GetHumanStatus
    {
        $gateway->execute($status = new GetHumanStatus($payment));

        return $status;
    }

    private function payment(int $totalAmount, string $currency = 'XNO'): Payment
    {
        $payment = new Payment();
        $payment->setNumber(uniqid());
        $payment->setCurrencyCode($currency);
        $payment->setTotalAmount($totalAmount);

        return $payment;
    }
}

/**
 * Answers each request with the next canned body and keeps the requests it was sent.
 */
final class FakeNode implements HttpClientInterface
{
    /**
     * @var list<RequestInterface>
     */
    public array $requests = [];

    /**
     * @param list<string> $answers
     */
    public function __construct(private array $answers)
    {
    }

    public function send(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $factory = new Psr17Factory();

        return $factory->createResponse(200)->withBody($factory->createStream((string) array_shift($this->answers)));
    }
}
