<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

/**
 * @template-covariant T of FilesystemEntryInterface
 * @extends \IteratorAggregate<int, T>
 */
interface DirectoryIteratorInterface extends \IteratorAggregate
{
    public DirectoryTraversalMode $mode { get; }
    public DirectoryTraversalOrder $order { get; }
    public ?int $maxDepth { get; }
    public ?int $limit { get; }
    public ?int $scanLimit { get; }
    /** @return DirectoryIteratorInterface<T> */
    public function withMode(DirectoryTraversalMode $mode): DirectoryIteratorInterface;
    /** @return DirectoryIteratorInterface<T> */
    public function withOrder(DirectoryTraversalOrder $order): DirectoryIteratorInterface;
    /** @return DirectoryIteratorInterface<T> */
    public function withMaxDepth(?int $maxDepth): DirectoryIteratorInterface;
    /** @return DirectoryIteratorInterface<T> */
    public function withLimit(?int $limit): DirectoryIteratorInterface;
    /** @return DirectoryIteratorInterface<T> */
    public function withScanLimit(?int $scanLimit): DirectoryIteratorInterface;
    /**
     * Intersect the current selection.
     * @return DirectoryIteratorInterface<T&FileInterface>
     */
    public function files(): DirectoryIteratorInterface;
    /**
     * Intersect the current selection.
     * @return DirectoryIteratorInterface<T&DirectoryInterface>
     */
    public function directories(): DirectoryIteratorInterface;
    /** @param callable(T): bool $predicate
     * @return DirectoryIteratorInterface<T>
     */
    public function filter(callable $predicate): DirectoryIteratorInterface;
    /** @return DirectoryIteratorInterface<T> */
    public function matching(string $pattern): DirectoryIteratorInterface;
    /** @param callable(DirectoryInterface): bool $predicate true excludes descendants, not the directory itself.
     * @return DirectoryIteratorInterface<T>
     */
    public function prune(callable $predicate): DirectoryIteratorInterface;
    /** @return \Traversable<int, T> */
    public function getIterator(): \Traversable;
}
