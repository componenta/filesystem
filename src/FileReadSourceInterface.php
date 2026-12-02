<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

/** Fresh read per call; never cache the full contents for replay. */
interface FileReadSourceInterface
{
    /** @return iterable<int, string> Nonempty LF-delimited bytes, terminators preserved; a zero-byte file yields no lines. */
    public function readLines(int $maxLineBytes, ?int $maxBytes): iterable;
    /** @return iterable<int, string> Consecutive nonempty chunks of chunkSize bytes, except possibly the final chunk. */
    public function readChunks(int $chunkSize, ?int $maxBytes): iterable;
}
