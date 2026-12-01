<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface FilesystemInterface
{
    public DirectoryInterface $root { get; }
    public function file(StoragePath|string $path): FileInterface;
    public function directory(StoragePath|string $path = ''): DirectoryInterface;
}
