<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

interface DirectoryMetadataProviderInterface extends DirectoryInterface
{
    public function metadata(): DirectoryMetadata;
}
