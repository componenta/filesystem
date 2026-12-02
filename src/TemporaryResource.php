<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

use Componenta\Filesystem\Exception\{EntryAlreadyExistsException, InvalidOperationException, TemporaryAllocationException, WriteException};

/**
 * Explicit, single-owner cleanup of a newly allocated logical path.
 * @template T of DeletableFileInterface|RecursiveDeletableDirectoryInterface
 */
final class TemporaryResource
{
    private TemporaryResourceState $lifecycle = TemporaryResourceState::Active;
    public TemporaryResourceState $state { get => $this->lifecycle; }

    /** @param T $entry */
    private function __construct(public readonly DeletableFileInterface|RecursiveDeletableDirectoryInterface $entry) {}

    /** @return self<ConditionalWritableFileInterface&DeletableFileInterface> */
    public static function createFile(WritableDirectoryInterface $parent): self
    {
        return self::allocate($parent, static function (string $name) use ($parent): ConditionalWritableFileInterface&DeletableFileInterface {
            $file = $parent->file($name);
            if (!$file instanceof ConditionalWritableFileInterface || !$file instanceof DeletableFileInterface) {
                throw new InvalidOperationException('Temporary files require conditional creation and deletion.');
            }
            return $file;
        }, static fn(ConditionalWritableFileInterface $file) => $file->writeWithMode('', WriteMode::Create));
    }

    /** @return self<WritableDirectoryInterface&ExclusiveCreatableDirectoryInterface&RecursiveDeletableDirectoryInterface> */
    public static function createDirectory(WritableDirectoryInterface $parent): self
    {
        return self::allocate($parent, static function (string $name) use ($parent): WritableDirectoryInterface&ExclusiveCreatableDirectoryInterface&RecursiveDeletableDirectoryInterface {
            $directory = $parent->directory($name);
            if (!$directory instanceof ExclusiveCreatableDirectoryInterface || !$directory instanceof RecursiveDeletableDirectoryInterface) {
                throw new InvalidOperationException('Temporary directories require exclusive creation and recursive deletion.');
            }
            return $directory;
        }, static fn(ExclusiveCreatableDirectoryInterface $directory) => $directory->createExclusive());
    }

    /**
     * @template E of DeletableFileInterface|RecursiveDeletableDirectoryInterface
     * @param callable(string): E $resolve
     * @param callable(E): void $create
     * @return self<E>
     */
    private static function allocate(WritableDirectoryInterface $parent, callable $resolve, callable $create): self
    {
        $collision = null;
        for ($i = 0; $i < 8; ++$i) {
            $name = 'tmp-' . bin2hex(random_bytes(16));
            $path = $parent->path->join($name);
            $entry = $resolve($name);
            if (!$entry->path->equals($path)) throw new InvalidOperationException('Unexpected temporary resource path.');
            try {
                $create($entry);
            } catch (EntryAlreadyExistsException $failure) {
                // Only a definitive collision is safe to retry. Never delete it.
                $collision = $failure;
                continue;
            } catch (\Throwable $failure) {
                throw new TemporaryAllocationException($path, $failure);
            }
            return new self($entry);
        }
        throw new WriteException('Temporary resource collision retry budget exhausted.', previous: $collision);
    }

    /** Stop owning the path without deleting it. */
    public function release(): void
    {
        if ($this->lifecycle === TemporaryResourceState::Released) return;
        if ($this->lifecycle !== TemporaryResourceState::Active) throw new InvalidOperationException('Temporary resource cannot be released.');
        $this->lifecycle = TemporaryResourceState::Released;
    }

    /** Attempt deletion once; never retry implicitly after an ambiguous failure. */
    public function close(): void
    {
        if ($this->lifecycle === TemporaryResourceState::Closed || $this->lifecycle === TemporaryResourceState::Released) return;
        if ($this->lifecycle !== TemporaryResourceState::Active) throw new InvalidOperationException('Temporary resource cannot be closed again.');
        $this->lifecycle = TemporaryResourceState::Cleaning;
        try {
            if ($this->entry instanceof RecursiveDeletableDirectoryInterface) $this->entry->deleteRecursively();
            else $this->entry->delete();
            $this->lifecycle = TemporaryResourceState::Closed;
        } catch (\Throwable $failure) {
            $this->lifecycle = TemporaryResourceState::CleanupFailed;
            throw $failure;
        }
    }

    private function __clone() {}

    /** @return never */
    public function __serialize(): array
    {
        throw new InvalidOperationException('Temporary resource ownership cannot be serialized.');
    }

    /** @param array<mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new InvalidOperationException('Temporary resource ownership cannot be unserialized.');
    }
}
