<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface AppendableFileInterface extends WritableFileInterface
{
    /** Append binary bytes; creates missing file when parent exists. */
    public function append(string $content): void;
}
