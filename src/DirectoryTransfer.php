<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

use Componenta\Filesystem\Exception\{InvalidOperationException, TransferSourceDeletionException};

/** Portable, create-only directory tree transfer between disjoint storage namespaces. */
final class DirectoryTransfer
{
    private function __construct() {}

    /** The caller must keep the source stable and ensure source/destination do not overlap. */
    public static function copy(
        DirectoryInterface $source,
        TreeImportableDirectoryInterface $destination,
        ?int $maxEntries = null,
        ?int $maxBytes = null,
    ): void {
        DirectoryTreePlan::validateLimits($maxEntries, $maxBytes);
        if ($source === $destination || $destination->path->isRoot) {
            throw new InvalidOperationException('Invalid directory transfer destination.');
        }
        $destination->importFrom($source, $maxEntries, $maxBytes);
    }

    /** Non-atomic copy/delete; caller excludes all concurrent endpoint changes and namespace aliases. */
    public static function move(
        RecursiveDeletableDirectoryInterface $source,
        TreeImportableDirectoryInterface $destination,
        ?int $maxEntries = null,
        ?int $maxBytes = null,
    ): void {
        if ($source->path->isRoot) throw new InvalidOperationException('Cannot move the storage root.');
        self::copy($source, $destination, $maxEntries, $maxBytes);
        try {
            $source->deleteRecursively();
        } catch (\Throwable $failure) {
            throw new TransferSourceDeletionException('Destination tree was published; source deletion failed or is unconfirmed.', previous: $failure);
        }
    }
}
