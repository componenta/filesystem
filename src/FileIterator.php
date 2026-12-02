<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

use Componenta\Filesystem\Exception\{InvalidOperationException, SizeLimitExceededException};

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
        // An iterable's PHPDoc value type is not enforced by the runtime.
        // Validate the portable boundary without prefetching or rereading.
        $remaining = $this->maxBytes;
        $maximum = $this->mode === FileReadMode::Lines ? $this->maxLineBytes : $this->chunkSize;
        foreach ($source as $bytes) {
            $bytes = self::validatePart($bytes);
            $length = strlen($bytes);
            if ($length > $maximum) {
                if ($this->mode === FileReadMode::Lines) {
                    throw new SizeLimitExceededException('File source exceeded the line byte limit.');
                }
                throw new InvalidOperationException('File source yielded an oversized chunk.');
            }
            if ($remaining !== null) {
                if ($length > $remaining) throw new SizeLimitExceededException('File source exceeded the total byte limit.');
                $remaining -= $length;
            }
            // Normalize keys independently of backend offsets.
            yield $bytes;
        }
    }

    private static function validatePart(mixed $bytes): string
    {
        if (!is_string($bytes) || $bytes === '') {
            throw new InvalidOperationException('File source must yield nonempty binary strings.');
        }
        return $bytes;
    }
}
