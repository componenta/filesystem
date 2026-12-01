<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

/** Optional capability: create an explicit directory (including an empty one). */
interface CreatableDirectoryInterface extends DirectoryInterface
{
    public function create(bool $recursive = false): void;
}
