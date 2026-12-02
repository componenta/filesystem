<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

/** Immutable observation; null timestamps mean unavailable, not the current time. */
final readonly class FileMetadata
{
    public ?\DateTimeImmutable $createdAt;
    public ?\DateTimeImmutable $modifiedAt;
    public ?\DateTimeImmutable $accessedAt;

    public function __construct(
        public int $size,
        ?\DateTimeImmutable $createdAt = null,
        ?\DateTimeImmutable $modifiedAt = null,
        ?\DateTimeImmutable $accessedAt = null,
    ) {
        if ($size < 0) throw new \InvalidArgumentException('Size must be nonnegative.');
        $utc = new \DateTimeZone('UTC');
        $this->createdAt = $createdAt === null ? null : \DateTimeImmutable::createFromInterface($createdAt)->setTimezone($utc);
        $this->modifiedAt = $modifiedAt === null ? null : \DateTimeImmutable::createFromInterface($modifiedAt)->setTimezone($utc);
        $this->accessedAt = $accessedAt === null ? null : \DateTimeImmutable::createFromInterface($accessedAt)->setTimezone($utc);
    }
}
