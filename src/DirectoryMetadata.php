<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

/** Immutable directory timestamp observation; no synthetic directory byte size. */
final readonly class DirectoryMetadata
{
    public ?\DateTimeImmutable $createdAt;
    public ?\DateTimeImmutable $modifiedAt;
    public ?\DateTimeImmutable $accessedAt;

    public function __construct(
        ?\DateTimeImmutable $createdAt = null,
        ?\DateTimeImmutable $modifiedAt = null,
        ?\DateTimeImmutable $accessedAt = null,
    ) {
        $utc = new \DateTimeZone('UTC');
        $this->createdAt = $createdAt === null ? null : \DateTimeImmutable::createFromInterface($createdAt)->setTimezone($utc);
        $this->modifiedAt = $modifiedAt === null ? null : \DateTimeImmutable::createFromInterface($modifiedAt)->setTimezone($utc);
        $this->accessedAt = $accessedAt === null ? null : \DateTimeImmutable::createFromInterface($accessedAt)->setTimezone($utc);
    }
}
