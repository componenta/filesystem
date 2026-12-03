<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

use Componenta\Filesystem\Exception\InvalidPathException;

/** A relative, portable storage address. Empty string denotes the root. */
final class StoragePath implements \Stringable
{
    public readonly string $value;
    public string $basename {
        get {
            $position = strrpos($this->value, '/');
            return $position === false ? $this->value : substr($this->value, $position + 1);
        }
    }
    public bool $isRoot { get => $this->value === ''; }
    public int $depth { get => $this->isRoot ? 0 : substr_count($this->value, '/') + 1; }
    public ?self $parent {
        get {
            if ($this->isRoot) return null;
            $position = strrpos($this->value, '/');
            return new self($position === false ? '' : substr($this->value, 0, $position));
        }
    }
    public ?string $extension {
        get {
            $name = $this->basename;
            $position = strrpos($name, '.');
            return $position === false || $position === 0 || $position === strlen($name) - 1
                ? null : substr($name, $position + 1);
        }
    }

    // Byte grammar shared by the UTF-8 fast path and engine-error fallback.
    private const string INVALID_SEGMENT = '(?:\A|/)\.{1,2}(?:/|\z)|[\\\\:\x00-\x1f\x7f]';

    public function __construct(string $value = '')
    {
        if (strlen($value) > 4096) {
            throw new InvalidPathException('Path must be valid UTF-8 and at most 4096 bytes.');
        }
        // A Unicode-mode match validates the entire UTF-8 subject before
        // evaluating this ASCII grammar. Keep the legacy checks on PCRE
        // failure (including unusual configured engine limits) and for root.
        $invalid = $value === '' ? false : preg_match('~\A/|/\z|//|' . self::INVALID_SEGMENT . '~u', $value);
        if ($invalid === false) {
            if (preg_match('//u', $value) !== 1) {
                throw new InvalidPathException('Path must be valid UTF-8 and at most 4096 bytes.');
            }
            $invalid = $value !== '' && (
                str_starts_with($value, '/') || str_ends_with($value, '/')
                || str_contains($value, '//')
                || preg_match('~' . self::INVALID_SEGMENT . '~', $value) !== 0
            ) ? 1 : 0;
        }
        if ($invalid !== 0) {
            throw new InvalidPathException('Invalid storage path segment.');
        }
        $this->value = $value;
    }

    public function join(string ...$segments): self
    {
        $length = strlen($this->value);
        foreach ($segments as $segment) {
            $separator = $length === 0 ? 0 : 1;
            if (strlen($segment) > 4096 - $length - $separator) {
                throw new InvalidPathException('Path exceeds 4096 bytes.');
            }
            // The constructor validates all other grammar rules on the final
            // path. These two segment-local rules cannot be inferred there:
            // a supplied slash can create extra segments, and joining an
            // empty segment to the root would otherwise return the root.
            if ($segment === '' || str_contains($segment, '/')) {
                throw new InvalidPathException('Invalid storage path segment.');
            }
            $length += strlen($segment) + $separator;
        }
        if ($segments === []) return $this;
        return new self(($this->isRoot ? '' : $this->value . '/') . implode('/', $segments));
    }

    public function equals(self $other): bool { return $this->value === $other->value; }

    /** Whether this validated path has exactly the specified direct parent. */
    public function isDirectChildOf(self $parent): bool
    {
        if ($this->isRoot) return false;
        $separator = strrpos($this->value, '/');
        if ($separator === false) return $parent->isRoot;
        return $separator === strlen($parent->value)
            && str_starts_with($this->value, $parent->value);
    }

    /** Strict ancestor: a path is not its own ancestor. */
    public function isAncestorOf(self $other): bool
    {
        return !$this->equals($other) && ($this->isRoot || str_starts_with($other->value, $this->value . '/'));
    }

    /** @return array{value: string} */
    public function __serialize(): array
    {
        return ['value' => $this->value];
    }

    /** @param array<mixed> $data */
    public function __unserialize(array $data): void
    {
        if (array_keys($data) !== ['value'] || !is_string($data['value'])) {
            throw new InvalidPathException('Invalid serialized storage path.');
        }
        $this->__construct($data['value']);
    }

    public function __toString(): string { return $this->value; }
}
