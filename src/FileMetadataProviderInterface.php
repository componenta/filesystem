<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface FileMetadataProviderInterface extends FileInterface
{
    public function metadata(): FileMetadata;
}
