<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface RangeReadableFileInterface extends FileInterface
{
    /** Zero-based byte offset; return up to length bytes, empty beyond EOF. */
    public function readRange(int $offset, int $length): string;
}
