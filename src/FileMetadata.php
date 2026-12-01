<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

final readonly class FileMetadata
{
    public function __construct(public int $size)
    {
        if ($size < 0) throw new \InvalidArgumentException('Size must be nonnegative.');
    }
}
