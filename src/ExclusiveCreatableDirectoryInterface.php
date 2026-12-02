<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

/** Optional capability: exclusively create one directory under an existing parent. */
interface ExclusiveCreatableDirectoryInterface extends CreatableDirectoryInterface
{
    /** Fail with EntryAlreadyExistsException if the address is occupied by a supported entry. */
    public function createExclusive(): void;
}
