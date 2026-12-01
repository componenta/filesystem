<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface WritableDirectoryInterface extends DirectoryInterface
{
    public function file(string $name): WritableFileInterface;
    public function directory(string $name): WritableDirectoryInterface;
}
