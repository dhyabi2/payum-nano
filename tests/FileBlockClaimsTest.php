<?php

declare(strict_types=1);

namespace PayumNano\Tests;

use Payum\Core\Exception\InvalidArgumentException;
use PayumNano\FileBlockClaims;
use PayumNano\InMemoryBlockClaims;
use PHPUnit\Framework\TestCase;
use function bin2hex;
use function glob;
use function is_dir;
use function mkdir;
use function random_bytes;
use function rmdir;
use function str_repeat;
use function strtolower;
use function sys_get_temp_dir;
use function unlink;

final class FileBlockClaimsTest extends TestCase
{
    private const HASH = '000D1BAEC8EC208142C99059B393051BAC8380F9B5A2E6B2489A277D81789F3F';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/payum-nano-claims-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testABlockShouldBelongToItsFirstClaimant(): void
    {
        $claims = new FileBlockClaims($this->directory);

        $this->assertTrue($claims->claim(self::HASH, 'order-1'));
        $this->assertTrue($claims->claim(self::HASH, 'order-1'));
        $this->assertFalse($claims->claim(self::HASH, 'order-2'));
    }

    public function testAClaimShouldHoldAcrossInstancesAndLetterCase(): void
    {
        $this->assertTrue((new FileBlockClaims($this->directory))->claim(self::HASH, 'order-1'));

        $this->assertFalse((new FileBlockClaims($this->directory . '/'))->claim(strtolower(self::HASH), 'order-2'));
    }

    public function testDifferentBlocksShouldBeClaimedIndependently(): void
    {
        $claims = new FileBlockClaims($this->directory);

        $this->assertTrue($claims->claim(self::HASH, 'order-1'));
        $this->assertTrue($claims->claim(str_repeat('A', 64), 'order-2'));
    }

    public function testShouldRefuseSomethingThatIsNotABlockHash(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new FileBlockClaims($this->directory))->claim('../../etc/passwd', 'order-1');
    }

    public function testShouldRefuseAMissingDirectory(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FileBlockClaims($this->directory . '/missing');
    }

    public function testInMemoryClaimsShouldFollowTheSameRule(): void
    {
        $claims = new InMemoryBlockClaims();

        $this->assertTrue($claims->claim(self::HASH, 'order-1'));
        $this->assertTrue($claims->claim(strtolower(self::HASH), 'order-1'));
        $this->assertFalse($claims->claim(self::HASH, 'order-2'));
    }
}
