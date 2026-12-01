<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface MovableFileInterface extends FileInterface
{
    /** Move within the same storage, without replacing an existing entry. */
    public function moveTo(StoragePath $destination): FileInterface;
}
