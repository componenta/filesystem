<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

/** @extends \IteratorAggregate<int, string> */
interface FileIteratorInterface extends \IteratorAggregate
{
    public FileReadMode $mode { get; }
    public int $chunkSize { get; }
    public int $maxLineBytes { get; }
    public ?int $maxBytes { get; }
    public function withMode(FileReadMode $mode): FileIteratorInterface;
    public function withChunkSize(int $chunkSize): FileIteratorInterface;
    public function withMaxLineBytes(int $maxLineBytes): FileIteratorInterface;
    public function withMaxBytes(?int $maxBytes): FileIteratorInterface;
    /** @return \Traversable<int, string> */
    public function getIterator(): \Traversable;
}
