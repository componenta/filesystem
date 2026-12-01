<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface WritableFilesystemInterface extends FilesystemInterface
{
    public WritableDirectoryInterface $root { get; }
    public function file(StoragePath|string $path): WritableFileInterface;
    public function directory(StoragePath|string $path = ''): WritableDirectoryInterface;
}
