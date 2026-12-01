# Componenta Filesystem

Framework-independent object-oriented storage contracts for PHP 8.4+. This is a development package, not a published release.

The core depends only on PHP and PSR-7 stream contracts. Storage adapters implement optional capabilities explicitly. File and directory handles reference paths; constructing a handle does not perform I/O or create a resource. Their `getIterator()` methods return specialized, covariant `IteratorAggregate` contracts.

- `StoragePath`: strict relative UTF-8 address; root is an empty string. Get-only property hooks expose `basename`, `extension`, `parent`, `depth`, and `isRoot`.
- `FileInterface`: complete reads, caller-owned read streams, and lazy line/chunk iteration.
- `DirectoryInterface`: child handles and lazy directory iteration.
- `FileIteratorInterface`: immutable `withMode()`, `withChunkSize()`, `withMaxLineBytes()`, `withMaxBytes()`.
- `DirectoryIteratorInterface<T>`: immutable traversal mode/order, depth, result and scan budgets, narrowing, glob matching, predicates and subtree pruning.
- Capabilities: write, conditional write, append, range read, metadata, copy, move, create directory, deletion, recursive deletion.

The core deliberately does not pretend that all adapters support atomic overwrite, empty directories, version checks, or cross-storage move. `WritableDirectoryInterface` only provides typed writable child handles; directory creation is independently optional. See [the storage contract](docs/contract.md) for detailed guarantees.

Portable tests: `tests/Contract/WritableFilesystemContract.php`. Supply a factory for a fresh isolated writable storage and assertion functions. The suite does not require the Memory adapter or rely on its insertion order.

## Development

```sh
composer install
composer test
```

The standalone core suite does not require the Memory adapter. The CI matrix checks PHP 8.4 and 8.5; its results are independent of local offline test evidence.
