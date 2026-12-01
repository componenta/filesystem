<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface FilesystemEntryInterface
{
    public StoragePath $path { get; }
    public string $name { get; }
    public ?DirectoryInterface $parent { get; }

    /** False only for a definitively absent entry of this kind. */
    public function exists(): bool;
}
