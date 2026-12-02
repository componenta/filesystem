<?php

declare(strict_types=1);

namespace Componenta\Filesystem\Tests\Contract;

use Componenta\Filesystem\{ConditionalWritableFileInterface, ExclusiveCreatableDirectoryInterface, TemporaryResource, TemporaryResourceState as State, WritableFilesystemInterface, WriteMode};
use Componenta\Filesystem\Exception\{EntryAlreadyExistsException, EntryNotFoundException, EntryTypeMismatchException, InvalidOperationException, TemporaryAllocationException};

/** Shared tests; the caller provides an initially empty writable storage. */
final class TemporaryResourceContract
{
    /**
     * @param callable(mixed, mixed, string): void $same
     * @param callable(class-string<\Throwable>, callable(): mixed): \Throwable $throws
     */
    public static function verify(WritableFilesystemInterface $storage, callable $same, callable $throws): void
    {
        $root = $storage->root;
        $same(true, $root instanceof ExclusiveCreatableDirectoryInterface, 'Exclusive directory capability');
        $throws(InvalidOperationException::class, static fn() => $root->createExclusive());
        $parent = $root->directory('work');
        $parent->createExclusive();
        $throws(EntryAlreadyExistsException::class, static fn() => $parent->createExclusive());
        // File allocation must classify a directory at its target as a
        // definitive collision, not confuse it with a wrong-kind parent.
        $occupiedDirectory = $root->file('work');
        if (!$occupiedDirectory instanceof ConditionalWritableFileInterface) {
            throw new \LogicException('Missing conditional creation capability.');
        }
        $throws(EntryAlreadyExistsException::class, static fn() => $occupiedDirectory->writeWithMode('wrong', WriteMode::Create));
        $same(true, $parent->exists(), 'Create collision preserves existing directory');
        $wrongParent = $storage->file('occupied/child');
        if (!$wrongParent instanceof ConditionalWritableFileInterface) {
            throw new \LogicException('Missing conditional creation capability.');
        }
        $root->file('occupied')->write('keep');
        $throws(EntryTypeMismatchException::class, static fn() => $wrongParent->writeWithMode('', WriteMode::Create));
        $throws(EntryAlreadyExistsException::class, static fn() => $root->directory('occupied')->createExclusive());
        $same('keep', $root->file('occupied')->read(), 'File collision does not overwrite');
        $throws(EntryNotFoundException::class, static fn() => $storage->directory('absent/child')->createExclusive());
        $throws(EntryTypeMismatchException::class, static fn() => $storage->directory('occupied/child')->createExclusive());
        $same(false, $storage->directory('absent')->exists(), 'No implicit parent creation');
        $file = TemporaryResource::createFile($parent);
        $same(State::Active, $file->state, 'Allocated');
        $same(true, $file->entry->path->parent->equals($parent->path), 'Allocated under parent');
        $same(1, preg_match('/\Atmp-[0-9a-f]{32}\z/D', $file->entry->name), 'Random name grammar');
        $same('', $file->entry->read(), 'Empty file');
        $file->entry->write("binary\0");
        $same("binary\0", $file->entry->read(), 'Ordinary file API');
        $file->close();
        $same(State::Closed, $file->state, 'Closed');
        $same(false, $file->entry->exists(), 'File removed');
        $file->entry->write('replacement');
        $file->close();
        $same('replacement', $file->entry->read(), 'Repeated close never removes replacement');
        $file->entry->delete();

        $directory = TemporaryResource::createDirectory($parent);
        $same(true, $directory->entry->exists(), 'Directory allocated');
        $directory->entry->directory('nested')->create();
        $directory->entry->directory('nested')->file('f')->write('x');
        $directory->close();
        $same(false, $directory->entry->exists(), 'Directory and descendants removed');

        $released = TemporaryResource::createFile($parent);
        $released->release();
        $released->close();
        $same(State::Released, $released->state, 'Released ownership');
        $same(true, $released->entry->exists(), 'Release preserves resource');
        $released->entry->delete();

        $abandoned = TemporaryResource::createDirectory($parent);
        $entry = $abandoned->entry;
        unset($abandoned);
        $same(true, $entry->exists(), 'No destructor deletion');
        $entry->deleteRecursively();

        $error = $throws(TemporaryAllocationException::class, static fn() => TemporaryResource::createFile($storage->directory('absent')));
        $same(true, $error->getPrevious() instanceof EntryNotFoundException, 'Allocation cause preserved');
        $same('absent', $error->path->parent->value, 'Failed candidate address preserved');
        $parent->delete();
        $same(false, $parent->exists(), 'No leftover temporary entries');
        $root->file('occupied')->delete();
    }
}
