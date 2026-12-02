<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

use Psr\Http\Message\StreamInterface;

interface ConditionalStreamWritableFileInterface extends WritableFileInterface
{
    /** Enforce the write-mode condition atomically, consume current position, never close input. */
    public function writeStreamWithMode(StreamInterface $stream, WriteMode $mode, ?int $maxBytes = null): void;
}
