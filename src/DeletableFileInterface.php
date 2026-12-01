<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface DeletableFileInterface extends FileInterface
{
    /** Delete the file; absent is a no-op, wrong entry kind is an error. */
    public function delete(): void;
}
