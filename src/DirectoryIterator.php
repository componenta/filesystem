<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

use Componenta\Filesystem\Exception\InvalidOperationException;
use Componenta\Filesystem\Exception\TraversalLimitExceededException;

use function str_contains;

/**
 * @template-covariant T of FilesystemEntryInterface
 * @implements DirectoryIteratorInterface<T>
 */
final class DirectoryIterator implements DirectoryIteratorInterface
{
    private const int FILES = 1;
    private const int DIRECTORIES = 2;
    private int $selection = self::FILES | self::DIRECTORIES;
    /** @var list<\Closure(FilesystemEntryInterface): bool> */
    private array $filters = [];
    /** @var list<\Closure(DirectoryInterface): bool> */
    private array $pruners = [];
    private DirectoryTraversalMode $traversalMode = DirectoryTraversalMode::NonRecursive;
    private DirectoryTraversalOrder $traversalOrder = DirectoryTraversalOrder::DepthFirst;
    private ?int $depthLimit = null;
    private ?int $resultLimit = null;
    private ?int $candidateLimit = null;
    public DirectoryTraversalMode $mode { get => $this->traversalMode; }
    public DirectoryTraversalOrder $order { get => $this->traversalOrder; }
    public ?int $maxDepth { get => $this->depthLimit; }
    public ?int $limit { get => $this->resultLimit; }
    public ?int $scanLimit { get => $this->candidateLimit; }

    public function __construct(private readonly DirectoryEntrySourceInterface $source, private readonly StoragePath $path) {}

    /** @return self<T> */
    public function withMode(DirectoryTraversalMode $mode): self { $copy = clone $this; $copy->traversalMode = $mode; return $copy; }
    /** @return self<T> */
    public function withOrder(DirectoryTraversalOrder $order): self { $copy = clone $this; $copy->traversalOrder = $order; return $copy; }
    /** @return self<T> */
    public function withMaxDepth(?int $maxDepth): self { self::validateLimit($maxDepth); $copy = clone $this; $copy->depthLimit = $maxDepth; return $copy; }
    /** @return self<T> */
    public function withLimit(?int $limit): self { self::validateLimit($limit); $copy = clone $this; $copy->resultLimit = $limit; return $copy; }
    /** @return self<T> */
    public function withScanLimit(?int $scanLimit): self { self::validateLimit($scanLimit); $copy = clone $this; $copy->candidateLimit = $scanLimit; return $copy; }
    /** @return self<T&FileInterface> */
    public function files(): self
    {
        /** @var self<T&FileInterface> $copy */
        $copy = clone $this;
        $copy->selection &= self::FILES;
        return $copy;
    }
    /** @return self<T&DirectoryInterface> */
    public function directories(): self
    {
        /** @var self<T&DirectoryInterface> $copy */
        $copy = clone $this;
        $copy->selection &= self::DIRECTORIES;
        return $copy;
    }
    /**
     * @param callable(T): bool $predicate
     * @return self<T>
     */
    public function filter(callable $predicate): self
    {
        $copy = clone $this;
        $copy->filters[] = static function (FilesystemEntryInterface $entry) use ($predicate): bool {
            // Selection only narrows. Every emitted candidate still satisfies T.
            /** @var T $entry */
            return $predicate($entry);
        };
        return $copy;
    }
    /** @return self<T> */
    public function matching(string $pattern): self
    {
        if ($pattern === '' || strlen($pattern) > 4096 || str_contains($pattern, '/') || str_contains($pattern, '\\') || str_contains($pattern, "\0")) {
            throw new \InvalidArgumentException('Expected a nonempty basename glob, not a path.');
        }
        $glob = BasenameGlob::compile($pattern);
        return $this->filter(static fn(FilesystemEntryInterface $entry): bool => $glob->matches($entry->name));
    }
    /**
     * @param callable(DirectoryInterface): bool $predicate
     * @return self<T>
     */
    public function prune(callable $predicate): self { $copy = clone $this; $copy->pruners[] = \Closure::fromCallable($predicate); return $copy; }

    private static function validateLimit(?int $limit): void
    {
        if ($limit !== null && $limit < 0) throw new \InvalidArgumentException('Limit must be nonnegative.');
    }

    /** @return \Traversable<int, T> */
    public function getIterator(): \Traversable
    {
        $depth = $this->mode === DirectoryTraversalMode::NonRecursive ? 1 : $this->maxDepth;
        if ($this->limit === 0 || $depth === 0 || $this->selection === 0) return;
        $scanned = 0;
        $emitted = 0;
        // No child can be descended into at depth one. Use the same
        // admission cursor directly, without a stack or a queue.
        if ($depth === 1) {
            $candidates = $this->children($this->path, $scanned);
        } elseif ($this->order === DirectoryTraversalOrder::DepthFirst) {
            $candidates = $this->depthFirst($this->path, 1, $depth, $scanned);
        } else {
            $candidates = $this->breadthFirst($depth, $scanned);
        }
        foreach ($candidates as $entry) {
            $kind = $entry instanceof DirectoryInterface ? self::DIRECTORIES : self::FILES;
            if (($this->selection & $kind) === 0) continue;
            foreach ($this->filters as $filter) if (!self::evaluate($filter, $entry)) continue 2;
            /** @var T $entry */
            yield $entry;
            if ($this->limit !== null && ++$emitted >= $this->limit) return;
        }
    }

    /** @return \Generator<int, FilesystemEntryInterface> */
    private function children(StoragePath $path, int &$scanned): \Generator
    {
        foreach ($this->source->entries($path) as $entry) {
            if ($this->scanLimit !== null && $scanned >= $this->scanLimit) {
                throw new TraversalLimitExceededException('Directory scan budget exceeded.');
            }
            ++$scanned;
            if ((!$entry instanceof FileInterface && !$entry instanceof DirectoryInterface)
                || !$entry->path->isDirectChildOf($path)) {
                throw new InvalidOperationException('Backend yielded an invalid direct child.');
            }
            yield $entry;
        }
    }

    /**
     * A by-reference callback can change only this local argument, not the traversal variable.
     * @template E of FilesystemEntryInterface
     * @param \Closure(E): bool $predicate
     * @param E $entry
     */
    private static function evaluate(\Closure $predicate, FilesystemEntryInterface $entry): bool
    {
        return $predicate($entry);
    }

    private function mayDescend(DirectoryInterface $entry): bool
    {
        foreach ($this->pruners as $pruner) if (self::evaluate($pruner, $entry)) return false;
        return true;
    }

    /** @return \Generator<int, FilesystemEntryInterface> */
    private function depthFirst(StoragePath $path, int $depth, ?int $maxDepth, int &$scanned): \Generator
    {
        // Keep only suspended direct-child cursors, not a recursive chain of
        // generator calls. Advance a parent only after its child's subtree
        // finishes: inspecting a sibling early would change scan budgets,
        // failure timing and callback order.
        /** @var list<array{\Generator<int, FilesystemEntryInterface>, int, bool}> $stack */
        $stack = [[$this->children($path, $scanned), $depth, false]];
        while ($stack !== []) {
            $top = count($stack) - 1;
            [$cursor, $currentDepth, $advance] = $stack[$top];
            if ($advance) $cursor->next();
            if (!$cursor->valid()) {
                array_pop($stack);
                continue;
            }

            $entry = $cursor->current();
            $stack[$top][2] = true;
            yield $entry;
            if ($entry instanceof DirectoryInterface
                && ($maxDepth === null || $currentDepth < $maxDepth)
                && $this->mayDescend($entry)) {
                $stack[] = [$this->children($entry->path, $scanned), $currentDepth + 1, false];
            }
        }
    }

    /** @return \Generator<int, FilesystemEntryInterface> */
    private function breadthFirst(?int $maxDepth, int &$scanned): \Generator
    {
        /** @var \SplQueue<array{StoragePath, int}> $pending */
        $pending = new \SplQueue();
        $pending->enqueue([$this->path, 1]);
        while (!$pending->isEmpty()) {
            [$path, $depth] = $pending->dequeue();
            foreach ($this->children($path, $scanned) as $entry) {
                yield $entry;
                if ($entry instanceof DirectoryInterface && ($maxDepth === null || $depth < $maxDepth) && $this->mayDescend($entry)) {
                    $pending->enqueue([$entry->path, $depth + 1]);
                }
            }
        }
    }
}
