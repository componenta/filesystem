<?php

declare(strict_types=1);

namespace Componenta\Filesystem\Exception;

/** Cleanup of an adapter-owned read stream failed, possibly after an earlier read error. */
class ReadCleanupException extends \RuntimeException implements FilesystemExceptionInterface
{
    public function __construct(\Throwable $closeFailure, public readonly ?\Throwable $readFailure = null)
    {
        parent::__construct('Unable to close owned read stream.', previous: $closeFailure);
    }
}
