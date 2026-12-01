<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface RecursiveDeletableDirectoryInterface extends DeletableDirectoryInterface
{
    /** Remove a non-root directory and its descendants. No atomicity promise. */
    public function deleteRecursively(): void;
}
