<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

use Psr\Http\Message\StreamInterface;

interface WritableFileInterface extends FileInterface
{
    /** Upsert. No implicit guarantee of atomic replacement across adapters. */
    public function write(string $content): void;
    /** Consume from current position; caller retains ownership. */
    public function writeStream(StreamInterface $stream, ?int $maxBytes = null): void;
}
