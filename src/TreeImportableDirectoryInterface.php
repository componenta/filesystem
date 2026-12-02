<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

/** A destination that can publish a complete new directory tree as one visible change. */
interface TreeImportableDirectoryInterface extends DirectoryInterface
{
    /**
     * Create-only content import. The parent must exist. No partial tree is published.
     * Limits count the root plus descendants and actual total file bytes, respectively.
     * Source and destination storages must be disjoint; the caller keeps the source stable.
     * A thrown operation may have published the complete tree (e.g. sync failure).
     */
    public function importFrom(DirectoryInterface $source, ?int $maxEntries = null, ?int $maxBytes = null): void;
}
