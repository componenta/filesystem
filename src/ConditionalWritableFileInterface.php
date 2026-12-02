<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface ConditionalWritableFileInterface extends WritableFileInterface
{
    /**
     * Create and Replace enforce existence conditions atomically.
     * With Create, an existing supported entry of either kind at the target
     * address is a definitive EntryAlreadyExistsException (no mutation).
     */
    public function writeWithMode(string $content, WriteMode $mode): void;
}
