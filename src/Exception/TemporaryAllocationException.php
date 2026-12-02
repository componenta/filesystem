<?php

declare(strict_types=1);

namespace Componenta\Filesystem\Exception;

use Componenta\Filesystem\StoragePath;

/** Allocation did not return successfully; the candidate may already exist. */
final class TemporaryAllocationException extends \RuntimeException implements FilesystemExceptionInterface
{
    public function __construct(public readonly StoragePath $path, \Throwable $previous)
    {
        parent::__construct('Temporary resource allocation failed; inspect the candidate before cleanup.', previous: $previous);
    }
}
