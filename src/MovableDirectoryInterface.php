<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface MovableDirectoryInterface extends DirectoryInterface
{
    /** Move subtree to an absent same-storage destination. */
    public function moveTo(StoragePath $destination): DirectoryInterface;
}
