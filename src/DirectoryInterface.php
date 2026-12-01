<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

/** @extends \IteratorAggregate<int, FilesystemEntryInterface> */
interface DirectoryInterface extends FilesystemEntryInterface, \IteratorAggregate
{
    /** Fresh immutable configuration; defaults to direct children. */
    public function getIterator(): DirectoryIteratorInterface;
    /** Resolve one child segment without accessing the backend. */
    public function file(string $name): FileInterface;
    public function directory(string $name): DirectoryInterface;
}
