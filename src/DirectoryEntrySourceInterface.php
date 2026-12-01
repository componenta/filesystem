<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface DirectoryEntrySourceInterface
{
    /** @return iterable<FilesystemEntryInterface> Immediate children only; lazy where supported. */
    public function entries(StoragePath $path): iterable;
}
