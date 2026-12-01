<?php

declare(strict_types=1);

namespace Componenta\Filesystem\Tests\Contract;

use Componenta\Filesystem\{ConditionalWritableFileInterface, CreatableDirectoryInterface, DeletableFileInterface, DirectoryTraversalMode, FileInterface, FileReadMode, FilesystemEntryInterface, RangeReadableFileInterface, WriteMode, WritableFilesystemInterface};
use Componenta\Filesystem\Exception\{EntryAlreadyExistsException, EntryNotFoundException, SizeLimitExceededException};

/** Portable, order-independent cases for an isolated, initially empty writable storage. */
final class WritableFilesystemContract
{
    /**
     * @param callable(): WritableFilesystemInterface $factory
     * @param callable(mixed, mixed, string): void $same
     * @param callable(class-string<\Throwable>, callable(): mixed): \Throwable $throws
     */
    public static function verify(callable $factory, callable $same, callable $throws): void
    {
        $fs = $factory();
        $same(true, $fs->root->path->isRoot, 'Root path');
        $same(true, $fs->root->exists(), 'Root exists');
        $same(null, $fs->root->parent, 'Root parent');
        $file = $fs->file('contract.txt');
        $same(false, $file->exists(), 'Handle does not create file');
        $throws(EntryNotFoundException::class, static fn() => $file->read());
        $data = "a\r\n\nlast\0";
        $file->write($data);
        $same(true, $file->exists(), 'File exists after write');
        $same($data, $file->read(strlen($data)), 'Binary round trip');
        $throws(SizeLimitExceededException::class, static fn() => $file->read(strlen($data) - 1));
        $same(["a\r\n", "\n", "last\0"], iterator_to_array($file, false), 'Default line iteration');
        $iterator = $file->getIterator()->withMode(FileReadMode::Chunks)->withChunkSize(2);
        $same(str_split($data, 2), iterator_to_array($iterator, false), 'Chunk iteration');
        $same(str_split($data, 2), iterator_to_array($iterator, false), 'Fresh repeated iteration');
        $same(['contract.txt'], self::paths($fs->root->getIterator()->files()), 'Direct listing');
        $stream = $file->readStream();
        try {
            $same($data, $stream->getContents(), 'Read stream starts at byte zero');
        } finally {
            $stream->close();
        }
        if ($file instanceof RangeReadableFileInterface) {
            $same(substr($data, 2, 4), $file->readRange(2, 4), 'Range capability');
        }
        if ($file instanceof ConditionalWritableFileInterface) {
            $throws(EntryAlreadyExistsException::class, static fn() => $file->writeWithMode('wrong', WriteMode::Create));
            $same($data, $file->read(), 'Conditional create must not overwrite');
            $file->writeWithMode('replacement', WriteMode::Replace);
            $same('replacement', $file->read(), 'Conditional replace');
        }
        $directory = $fs->directory('contract-dir');
        if ($directory instanceof CreatableDirectoryInterface) {
            $directory->create();
            $directory->file('child.txt')->write('child');
            $same(['contract-dir/child.txt'], self::paths($directory), 'Directory iteration');
            $same(['contract-dir/child.txt', 'contract.txt'], self::paths($fs->root->getIterator()->withMode(DirectoryTraversalMode::Recursive)->files()), 'Recursive file listing');
        }
        if ($file instanceof DeletableFileInterface) {
            $file->delete();
            $file->delete();
            $same(false, $file->exists(), 'Deletion is idempotent on absence');
        }
    }

    /** @param iterable<FilesystemEntryInterface> $entries
     *  @return list<string>
     */
    private static function paths(iterable $entries): array
    {
        $paths = [];
        foreach ($entries as $entry) $paths[] = $entry->path->value;
        sort($paths, SORT_STRING);
        return $paths;
    }
}
