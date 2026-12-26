# Componenta Filesystem

Framework-independent object-oriented storage contracts for PHP 8.4+. Releases are published on [GitHub](https://github.com/componenta/filesystem/releases).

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

## Portable file transfers and metadata

```php
use Componenta\Filesystem\FileTransfer;
use Componenta\Filesystem\WriteMode;

FileTransfer::copy($source, $destination, maxBytes: 64 * 1024 * 1024);
FileTransfer::copy($source, $destination, mode: WriteMode::Replace);
// Only with caller-enforced exclusive access to both endpoints:
FileTransfer::move($source, $newDestination);
```

The destination must implement `ConditionalStreamWritableFileInterface`. Copy is create-only by default and transfers contents using a source-owned PSR-7 stream, without requiring the source size or buffering in the transfer helper. Parent directories must exist. Move is explicitly non-atomic: it copies with `Create`, closes the source stream, and only then requests deletion. The caller must prevent concurrent changes to both endpoints (including aliases) and ensure the destination provides sufficient durability. No deletion is attempted after a copy or source-stream cleanup failure. See the [transfer contract](docs/contract.md#portable-file-transfers).

`FileMetadata` exposes size and optional UTC `createdAt`, `modifiedAt`, and `accessedAt` observations. Unavailable timestamps are `null`; metadata does not promise a stable snapshot or preservation across content-only transfers.

## Portable directory transfers

```php
use Componenta\Filesystem\DirectoryTransfer;

DirectoryTransfer::copy($sourceDirectory, $destinationDirectory, maxEntries: 10000, maxBytes: 512 * 1024 * 1024);
```

A destination implementing `TreeImportableDirectoryInterface` publishes a complete new tree without overwriting existing entries. Empty directories are included. `DirectoryTransfer::move` deletes the source only after successful import; it is not a cross-storage transaction. The caller must exclude concurrent source changes and overlapping storage namespaces. See [the directory transfer contract](docs/contract.md#portable-directory-transfers).

`DirectoryMetadataProviderInterface` provides immutable `DirectoryMetadata` with optional UTC creation, modification and access timestamps. Directory size is not synthesized from native stat sizes.

## Temporary resources

```php
use Componenta\Filesystem\TemporaryResource;

$temporary = TemporaryResource::createDirectory($storage->root);
try {
    $temporary->entry->file('payload')->write('data');
} finally {
    $temporary->close();
}
```

`createFile` allocates an empty file using conditional creation; `createDirectory` uses the optional `ExclusiveCreatableDirectoryInterface`. Both use cryptographically random names, bounded collision retries and explicit ownership. `close()` removes the file or recursively deletes the directory; `release()` leaves it in place. There is deliberately no destructor cleanup. The caller must exclusively control the temporary path and its ancestors until close/release. See [the temporary resource contract](docs/contract.md#temporary-resources).

## Updating timestamps

```php
$file->setTimestamps($modifiedAt, $accessedAt);
$directory->setTimestamps($modifiedAt, $accessedAt);
```

This optional capability is declared by `TimestampWritableEntryInterface`. Both dates are explicit, and the entry must already exist. Timestamp resolution depends on the adapter; this does not change contents or creation time, and does not provide an atomic content/metadata transfer. See [timestamp mutation semantics](docs/contract.md#timestamp-mutation).

For reproducible executable-line coverage with Xdebug installed, run `composer coverage`; see [measurement details](docs/contract.md#coverage-measurement). This is separate from the ordinary assertion counts.

A shared `ReadCleanupException` preserves the primary read failure and cleanup failure when an adapter cannot close an owned stream. Adapter-specific subclasses may retain further causes.

Automatic operator mutation audit: run `composer mutate:automatic` followed by `composer mutate:report` with the installed development dependencies. The automatic audit covers all occurrences of its declared operators; the report separates survived, invalid and inconclusive mutations. See [the audit contract](docs/contract.md#automatic-operator-mutation-audit). It is not a general MSI.

Basename glob matching is case-sensitive and deterministic over UTF-8 code points, independent of the process locale. See the [glob contract](docs/contract.md#basename-glob-semantics). `composer coverage:branches` is an explicit opcode diagnostic; Xdebug branch instrumentation failures are not counted as coverage. See [diagnostic branch coverage](docs/contract.md#diagnostic-branch-coverage).
