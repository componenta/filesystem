<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

final readonly class FileIterator implements FileIteratorInterface
{
    public function __construct(
        private FileReadSourceInterface $source,
        public FileReadMode $mode = FileReadMode::Lines,
        public int $chunkSize = 65536,
        public int $maxLineBytes = 1048576,
        public ?int $maxBytes = null,
    ) {
        if ($chunkSize < 1 || $maxLineBytes < 1 || ($maxBytes !== null && $maxBytes < 0)) {
            throw new \InvalidArgumentException('Invalid read limits.');
        }
    }

    public function withMode(FileReadMode $mode): self { return new self($this->source, $mode, $this->chunkSize, $this->maxLineBytes, $this->maxBytes); }
    public function withChunkSize(int $chunkSize): self { return new self($this->source, $this->mode, $chunkSize, $this->maxLineBytes, $this->maxBytes); }
    public function withMaxLineBytes(int $maxLineBytes): self { return new self($this->source, $this->mode, $this->chunkSize, $maxLineBytes, $this->maxBytes); }
    public function withMaxBytes(?int $maxBytes): self { return new self($this->source, $this->mode, $this->chunkSize, $this->maxLineBytes, $maxBytes); }

    public function getIterator(): \Traversable
    {
        $source = match ($this->mode) {
            FileReadMode::Lines => $this->source->readLines($this->maxLineBytes, $this->maxBytes),
            FileReadMode::Chunks => $this->source->readChunks($this->chunkSize, $this->maxBytes),
        };
        // Normalize keys independently of backend offsets.
        foreach ($source as $bytes) yield $bytes;
    }
}
