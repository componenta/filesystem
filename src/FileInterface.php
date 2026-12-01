<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

use Psr\Http\Message\StreamInterface;

/** @extends \IteratorAggregate<int, string> */
interface FileInterface extends FilesystemEntryInterface, \IteratorAggregate
{
    public ?string $extension { get; }

    /** Fresh immutable configuration; defaults to bounded LF-delimited lines. */
    public function getIterator(): FileIteratorInterface;
    /** Complete binary content, or a size-limit exception (no truncation). */
    public function read(?int $maxBytes = null): string;
    /** Independent readable stream positioned at start; caller closes it. */
    public function readStream(): StreamInterface;
}
