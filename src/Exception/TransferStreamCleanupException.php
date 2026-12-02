<?php

declare(strict_types=1);

namespace Componenta\Filesystem\Exception;

/** A transfer-owned source stream could not be closed. */
final class TransferStreamCleanupException extends \RuntimeException implements FilesystemExceptionInterface
{
    public function __construct(
        public readonly ?bool $destinationWritten,
        public readonly ?\Throwable $operationFailure,
        public readonly \Throwable $cleanupFailure,
    ) {
        parent::__construct('Cannot close the transfer source stream.', previous: $operationFailure ?? $cleanupFailure);
    }
}
