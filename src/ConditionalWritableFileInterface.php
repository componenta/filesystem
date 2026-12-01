<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface ConditionalWritableFileInterface extends WritableFileInterface
{
    /** Create and Replace enforce existence conditions atomically. */
    public function writeWithMode(string $content, WriteMode $mode): void;
}
