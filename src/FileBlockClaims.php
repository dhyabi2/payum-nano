<?php

declare(strict_types=1);

namespace PayumNano;

use Payum\Core\Exception\InvalidArgumentException;
use Payum\Core\Exception\RuntimeException;
use function fclose;
use function file_get_contents;
use function fopen;
use function fwrite;
use function is_dir;
use function is_file;
use function preg_match;
use function rtrim;
use function sprintf;
use function strtoupper;
use function usleep;

/**
 * Keeps one file per claimed block in a directory. A file is created with fopen's "x" mode, which fails when the
 * file exists, so two processes cannot both claim a block. Keep the directory for as long as you keep payments.
 */
final class FileBlockClaims implements BlockClaims
{
    private readonly string $directory;

    public function __construct(string $directory)
    {
        if (! is_dir($directory)) {
            throw new InvalidArgumentException(sprintf('%s is not a directory.', $directory));
        }

        $this->directory = rtrim($directory, '/\\');
    }

    public function claim(string $blockHash, string $claimant): bool
    {
        if (1 !== preg_match('/^[0-9A-Fa-f]{64}$/D', $blockHash)) {
            throw new InvalidArgumentException(sprintf('%s is not a Nano block hash.', $blockHash));
        }

        $path = $this->directory . '/' . strtoupper($blockHash) . '.claim';
        $handle = @fopen($path, 'x');

        if (false !== $handle) {
            $written = fwrite($handle, $claimant);
            fclose($handle);

            if (false === $written) {
                throw new RuntimeException(sprintf('Could not write the claim %s.', $path));
            }

            return true;
        }

        if (! is_file($path)) {
            throw new RuntimeException(sprintf('Could not create the claim %s.', $path));
        }

        // The file exists. Its writer may still be between fopen and fwrite, so allow it a moment.
        for ($attempt = 0; $attempt < 50; ++$attempt) {
            $holder = file_get_contents($path);

            if (false !== $holder && '' !== $holder) {
                return $holder === $claimant;
            }

            usleep(10000);
        }

        throw new RuntimeException(sprintf('The claim %s stayed empty.', $path));
    }
}
