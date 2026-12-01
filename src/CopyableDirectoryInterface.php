<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface CopyableDirectoryInterface extends DirectoryInterface
{
    /** Copy subtree to an absent same-storage destination. */
    public function copyTo(StoragePath $destination): DirectoryInterface;
}
