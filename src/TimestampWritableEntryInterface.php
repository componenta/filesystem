<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

/** Optional capability: explicitly set the modification and access times of an existing entry. */
interface TimestampWritableEntryInterface extends FilesystemEntryInterface
{
    /**
     * Set both timestamps at the backend's documented precision.
     * Never create a missing entry or change its content, kind or creation timestamp.
     * A backend failure may occur after the update has been applied.
     */
    public function setTimestamps(\DateTimeImmutable $modifiedAt, \DateTimeImmutable $accessedAt): void;
}
