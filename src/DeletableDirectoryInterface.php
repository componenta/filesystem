<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface DeletableDirectoryInterface extends DirectoryInterface
{
    /** Remove an empty non-root directory. Absent is a no-op. */
    public function delete(): void;
}
