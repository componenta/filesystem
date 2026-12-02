<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

use Componenta\Filesystem\Exception\{InvalidOperationException, TransferSourceDeletionException, TransferStreamCleanupException};

/** Portable content-only transfer between file handles, without backend-specific identity or locks. */
final class FileTransfer
{
    private function __construct() {}

    /**
     * Copy through an owned readable stream. Create-only unless an explicit mode is supplied.
     * The destination adapter defines its publication/failure guarantees.
     */
    public static function copy(
        FileInterface $source,
        ConditionalStreamWritableFileInterface $destination,
        ?int $maxBytes = null,
        WriteMode $mode = WriteMode::Create,
    ): void {
        if ($maxBytes !== null && $maxBytes < 0) throw new \InvalidArgumentException('Limit must be nonnegative.');
        if ($source === $destination) throw new InvalidOperationException('Cannot transfer a file onto the same handle.');
        $stream = $source->readStream();
        $failure = null;
        $written = false;
        try {
            $destination->writeStreamWithMode($stream, $mode, $maxBytes);
            $written = true;
        } catch (\Throwable $e) {
            $failure = $e;
            throw $e;
        } finally {
            try {
                $stream->close();
            } catch (\Throwable $cleanup) {
                // A thrown write can already have published; do not infer rollback.
                throw new TransferStreamCleanupException($written ? true : null, $failure, $cleanup);
            }
        }
    }

    /**
     * Non-atomic create-only copy followed by deletion. The caller must prevent
     * all concurrent changes to the source and destination, including aliases,
     * throughout this operation and ensure the destination meets durability needs.
     * No deletion is attempted after a failed copy or source-stream cleanup.
     */
    public static function move(
        DeletableFileInterface $source,
        ConditionalStreamWritableFileInterface $destination,
        ?int $maxBytes = null,
    ): void {
        self::copy($source, $destination, $maxBytes);
        try {
            $source->delete();
        } catch (\Throwable $e) {
            throw new TransferSourceDeletionException('Destination write completed; source deletion failed or is unconfirmed.', previous: $e);
        }
    }
}
