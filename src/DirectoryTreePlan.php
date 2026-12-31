<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

use Componenta\Filesystem\Exception\{InvalidOperationException, TraversalLimitExceededException};

use function substr;

/** Shared adapter utility. A bounded parent-before-child plan of rebased logical entries. */
final class DirectoryTreePlan
{
    private function __construct() {}

    public static function validateLimits(?int $maxEntries, ?int $maxBytes): void
    {
        if ($maxEntries !== null && $maxEntries < 1) throw new \InvalidArgumentException('Tree entry budget must be positive.');
        if ($maxBytes !== null && $maxBytes < 0) throw new \InvalidArgumentException('Tree byte budget must be nonnegative.');
    }

    /**
     * A true entry denotes a directory, otherwise the value is its source file handle.
     * No file contents are read here. Iterators must obey the directory contract.
     * @return list<array{StoragePath, true|FileInterface}>
     */
    public static function build(DirectoryInterface $source, StoragePath $destination, ?int $maxEntries = null): array
    {
        self::validateLimits($maxEntries, null);
        if ($destination->isRoot) throw new InvalidOperationException('Cannot import onto the storage root.');
        $root = $source->path;
        $plan = [[$destination, true]];
        // Prefix keys so numeric logical paths cannot coerce to PHP integer keys.
        $seen = ['/' . $root->value => true];
        $prefixLength = $root->isRoot ? 0 : strlen($root->value) + 1;
        foreach ($source->getIterator()->withMode(DirectoryTraversalMode::Recursive)->withOrder(DirectoryTraversalOrder::BreadthFirst) as $entry) {
            if ($maxEntries !== null && count($plan) >= $maxEntries) {
                throw new TraversalLimitExceededException('Directory import entry budget exceeded.');
            }
            $directory = $entry instanceof DirectoryInterface;
            $file = $entry instanceof FileInterface;
            if ($directory === $file) throw new InvalidOperationException('Unsupported directory import entry kind.');
            $path = $entry->path;
            $key = '/' . $path->value;
            $parent = $path->parent;
            if (!$root->isAncestorOf($path) || $parent === null
                || ($seen['/' . $parent->value] ?? false) !== true || array_key_exists($key, $seen)) {
                throw new InvalidOperationException('Invalid, duplicate or out-of-order directory import entry.');
            }
            $target = new StoragePath($destination->value . '/' . substr($path->value, $prefixLength));
            $seen[$key] = $directory;
            if ($entry instanceof FileInterface) $plan[] = [$target, $entry];
            else $plan[] = [$target, true];
        }
        return $plan;
    }
}
