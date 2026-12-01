<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface CopyableFileInterface extends FileInterface
{
    /** Copy to an absent same-storage destination. */
    public function copyTo(StoragePath $destination): FileInterface;
}
