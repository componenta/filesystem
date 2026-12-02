<?php

declare(strict_types=1);

namespace Componenta\Filesystem\Tests\Contract;

use Componenta\Filesystem\{DirectoryMetadataProviderInterface, ExclusiveCreatableDirectoryInterface, FileMetadataProviderInterface, TimestampWritableEntryInterface, WritableFilesystemInterface};
use Componenta\Filesystem\Exception\{EntryNotFoundException, EntryTypeMismatchException};

/** Optional timestamp mutation contract, at the adapter's advertised precision. */
final class TimestampMutationContract
{
    /**
     * @param callable(mixed, mixed, string): void $same
     * @param callable(class-string<\Throwable>, callable(): mixed): \Throwable $throws
     */
    public static function verify(WritableFilesystemInterface $storage, bool $subseconds, callable $same, callable $throws): void
    {
        $directory = $storage->directory('timestamps');
        $file = $directory->file('data');
        if (!$directory instanceof ExclusiveCreatableDirectoryInterface
            || !$directory instanceof TimestampWritableEntryInterface
            || !$directory instanceof DirectoryMetadataProviderInterface
            || !$file instanceof TimestampWritableEntryInterface
            || !$file instanceof FileMetadataProviderInterface) {
            throw new \LogicException('Missing timestamp contract capability.');
        }
        $mtime = new \DateTimeImmutable('2026-01-02T03:04:05.123456+05:00');
        $atime = new \DateTimeImmutable('2025-11-02T08:07:06.654321-03:00');
        $format = $subseconds ? 'U.u' : 'U';
        $throws(EntryNotFoundException::class, static fn() => $directory->setTimestamps($mtime, $atime));
        $same(false, $directory->exists(), 'Timestamp update never creates directory');
        $directory->createExclusive();
        $throws(EntryNotFoundException::class, static fn() => $file->setTimestamps($mtime, $atime));
        $same(false, $file->exists(), 'Timestamp update never creates file');
        $file->write("binary\0");
        $original = $file->metadata();
        $file->setTimestamps($mtime, $atime);
        $metadata = $file->metadata();
        $same(7, $metadata->size, 'Size unchanged');
        $same($original->createdAt?->format('U.u'), $metadata->createdAt?->format('U.u'), 'Creation time unchanged');
        $same($mtime->format($format), $metadata->modifiedAt?->format($format), 'Modification time');
        $same($atime->format($format), $metadata->accessedAt?->format($format), 'Access time');
        $same('UTC', $metadata->modifiedAt?->getTimezone()->getName(), 'UTC modification time');
        $same('UTC', $metadata->accessedAt?->getTimezone()->getName(), 'UTC access time');
        $same("binary\0", $file->read(), 'Content unchanged');
        $before = $directory->metadata();
        $directory->setTimestamps($mtime, $atime);
        $metadata = $directory->metadata();
        $same($before->createdAt?->format('U.u'), $metadata->createdAt?->format('U.u'), 'Directory creation unchanged');
        $same($mtime->format($format), $metadata->modifiedAt?->format($format), 'Directory modification time');
        $same($atime->format($format), $metadata->accessedAt?->format($format), 'Directory access time');
        $same(true, $directory->file('data')->exists(), 'Children preserved');
        $throws(EntryTypeMismatchException::class, static fn() => $storage->file('timestamps')->setTimestamps($mtime, $atime));
        $throws(EntryTypeMismatchException::class, static fn() => $storage->directory('timestamps/data')->setTimestamps($mtime, $atime));
    }
}
