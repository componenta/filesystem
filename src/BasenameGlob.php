<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

use Componenta\Filesystem\Exception\InvalidOperationException;

use function in_array;
use function preg_match;
use function str_contains;
use function str_starts_with;
use function strpos;
use function substr;

/** @internal Locale-independent, case-sensitive basename glob over UTF-8 code points. */
final readonly class BasenameGlob
{
    /** @param list<string|\Closure(string): bool> $tokens
     * @param list<string> $literalSegments Anchored prefix/suffix and nonempty intermediate runs for multi-star patterns.
     */
    private function __construct(
        private array $tokens,
        private int $minimumLength,
        private int $lastStar,
        private ?string $literal,
        private ?string $literalSuffix = null,
        private array $literalSegments = [],
    ) {}

    public static function compile(string $pattern): self
    {
        $chars = preg_split('//u', $pattern, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) throw new \InvalidArgumentException('Glob pattern must be valid UTF-8.');
        // Literal/star-only patterns can use native byte comparisons and
        // ordered substring searches after UTF-8 admission.
        // Keep preg_split above so compilation failures retain their meaning.
        if (strpbrk($pattern, '[?') === false) {
            $first = strpos($pattern, '*');
            if ($first === false) return new self([], count($chars), -1, $pattern);
            $after = $first + strspn($pattern, '*', $first);
            if (strpos($pattern, '*', $after) === false) {
                $prefix = substr($pattern, 0, $first);
                $suffix = substr($pattern, $after);
                return new self([], strlen($prefix) + strlen($suffix), -1, $prefix, $suffix);
            }
            $parts = explode('*', $pattern);
            // Only the interior empty runs may be omitted. Preserve the
            // anchored prefix and suffix even when they are empty strings.
            $segments = [$parts[0]];
            $minimum = strlen($parts[0]);
            for ($i = 1, $last = count($parts) - 1; $i < $last; ++$i) {
                if ($parts[$i] === '') continue;
                $segments[] = $parts[$i];
                $minimum += strlen($parts[$i]);
            }
            $suffix = $parts[count($parts) - 1];
            $segments[] = $suffix;
            return new self([], $minimum + strlen($suffix), -1, null, null, $segments);
        }
        $tokens = [];
        // Without a closing bracket or an unsupported class prefix, every
        // '[' is literal. Avoid rescanning the suffix for each such opener.
        $mayContainClass = str_contains($pattern, ']') || str_contains($pattern, '[.') || str_contains($pattern, '[=');
        // A failed class scan proves that its visited scanner positions
        // cannot reach a closing bracket or a syntax error. Cache only those
        // positions, not the characters skipped inside a named class or the
        // initial literal ']' (a later opener can interpret them differently).
        /** @var array<int, true> $failedOffsets */
        $failedOffsets = [];
        for ($i = 0, $count = count($chars); $i < $count; ++$i) {
            $char = $chars[$i];
            if ($char === '[' && $mayContainClass) {
                $class = self::characterClass($chars, $i, $failedOffsets);
                $tokens[] = $class ?? $char;
            } elseif ($char !== '*' || ($tokens[count($tokens) - 1] ?? null) !== '*') {
                $tokens[] = $char;
            }
        }
        $stars = array_keys($tokens, '*', true);
        // Every recognized character class reduces the token count; with
        // no wildcard and no class, the original UTF-8 bytes are literal.
        $literal = $stars === [] && count($tokens) === count($chars) && !str_contains($pattern, '?')
            ? $pattern : null;
        return new self($tokens, count($tokens) - count($stars), $stars === [] ? -1 : $stars[count($stars) - 1], $literal);
    }

    /**
     * @param list<string> $chars
     * @param array<int, true> $failedOffsets
     * @return (\Closure(string): bool)|null
     */
    private static function characterClass(array $chars, int &$index, array &$failedOffsets): ?\Closure
    {
        $i = $index + 1;
        $negated = in_array($chars[$i] ?? null, ['!', '^'], true);
        if ($negated) ++$i;
        /** @var list<string|list<array{string,string}>> $items */
        $items = [];
        // A closing bracket is literal when it is the first class member.
        if (($chars[$i] ?? null) === ']') {
            $items[] = ']';
            ++$i;
        }
        $length = count($chars);
        $visited = [];
        for (; $i < $length; ++$i) {
            if (isset($failedOffsets[$i])) break;
            $char = $chars[$i];
            if ($char === ']') break;
            $visited[] = $i;
            if ($char === '[') {
                $next = $chars[$i + 1] ?? null;
                if ($next === ':') {
                    $name = '';
                    for ($j = $i + 2; $j < $length; ++$j) {
                        $member = $chars[$j];
                        if ($member === ':' || $member === ']') break;
                        $name .= $member;
                    }
                    if (($chars[$j] ?? null) === ':' && ($chars[$j + 1] ?? null) === ']') {
                        $items[] = self::namedClass($name);
                        $i = $j + 1; // The loop advances past the inner closing bracket.
                        continue;
                    }
                } elseif ($next === '.' || $next === '=') {
                    throw new \InvalidArgumentException('Locale-dependent collating and equivalence classes are unsupported.');
                }
            }
            $items[] = $char;
        }
        if (($chars[$i] ?? null) !== ']' || $items === []) {
            foreach ($visited as $offset) $failedOffsets[$offset] = true;
            return null;
        }
        $ranges = [];
        for ($j = 0, $count = count($items); $j < $count; ++$j) {
            $item = $items[$j];
            if (is_array($item)) {
                foreach ($item as $range) $ranges[] = $range;
                continue;
            }
            $end = $items[$j + 2] ?? null;
            if (($items[$j + 1] ?? null) === '-' && is_string($end)) {
                if (strcmp($item, $end) > 0) throw new \InvalidArgumentException('Descending glob character range.');
                $ranges[] = [$item, $end];
                $j += 2;
            } else {
                $ranges[] = [$item, $item];
            }
        }
        $index = $i;
        // Sorting is worthwhile only for larger classes. Coalesce overlaps
        // so both endpoints are ordered and binary search is sound.
        if (count($ranges) >= 16) {
            // Preserve the cheap hit for the original first interval as
            // well as bounding the cost of late hits and misses.
            [$firstStart, $firstEnd] = $ranges[0];
            usort($ranges, static fn(array $a, array $b): int => strcmp($a[0], $b[0]));
            /** @var list<array{string,string}> $merged */
            $merged = [$ranges[0]];
            for ($k = 1, $rangeCount = count($ranges); $k < $rangeCount; ++$k) {
                [$first, $last] = $ranges[$k];
                $tail = count($merged) - 1;
                if (strcmp($first, $merged[$tail][1]) <= 0) {
                    if (strcmp($last, $merged[$tail][1]) > 0) $merged[$tail] = [$merged[$tail][0], $last];
                } else {
                    $merged[] = [$first, $last];
                }
            }
            $ranges = $merged;
            if (count($ranges) >= 16) {
                return static function (string $char) use ($ranges, $negated, $firstStart, $firstEnd): bool {
                    if (strcmp($char, $firstStart) >= 0 && strcmp($char, $firstEnd) <= 0) return !$negated;
                    $low = 0;
                    $high = count($ranges) - 1;
                    while ($low <= $high) {
                        $mid = $low + intdiv($high - $low, 2);
                        [$first, $last] = $ranges[$mid];
                        if (strcmp($char, $first) < 0) $high = $mid - 1;
                        elseif (strcmp($char, $last) > 0) $low = $mid + 1;
                        else return !$negated;
                    }
                    return $negated;
                };
            }
        }
        return static function (string $char) use ($ranges, $negated): bool {
            foreach ($ranges as [$first, $last]) {
                // For valid UTF-8, unsigned byte order preserves code-point order.
                if (strcmp($char, $first) >= 0 && strcmp($char, $last) <= 0) return !$negated;
            }
            return $negated;
        };
    }

    /** @return list<array{string,string}> ASCII definitions, independent of LC_CTYPE. */
    private static function namedClass(string $name): array
    {
        return match ($name) {
            'alnum' => [['0','9'],['A','Z'],['a','z']],
            'alpha' => [['A','Z'],['a','z']],
            'blank' => [["\t","\t"],[' ',' ']],
            'cntrl' => [["\x00","\x1f"],["\x7f","\x7f"]],
            'digit' => [['0','9']],
            'graph' => [['!','~']],
            'lower' => [['a','z']],
            'print' => [[' ','~']],
            'punct' => [['!','/'],[':','@'],['[',"\x60"],['{','~']],
            'space' => [["\t","\r"],[' ',' ']],
            'upper' => [['A','Z']],
            'xdigit' => [['0','9'],['A','F'],['a','f']],
            default => throw new \InvalidArgumentException('Unsupported glob character class.'),
        };
    }

    /** Match a multi-star pattern without allocating code-point arrays. */
    private function matchesLiteralRuns(string $name): bool
    {
        if (preg_match('//u', $name) !== 1) {
            throw new InvalidOperationException('Backend yielded an invalid UTF-8 basename.');
        }
        $last = count($this->literalSegments) - 1;
        $prefix = $this->literalSegments[0];
        $suffix = $this->literalSegments[$last];
        $nameLength = strlen($name);
        if ($nameLength < $this->minimumLength || !str_starts_with($name, $prefix) || !str_ends_with($name, $suffix)) return false;

        // Match each interior run at its earliest occurrence. A later
        // occurrence cannot leave more room for the subsequent runs.
        // Valid UTF-8 is self-synchronizing: a literal run cannot begin
        // in a continuation byte. Reserve the complete anchored suffix.
        $offset = strlen($prefix);
        $end = $nameLength - strlen($suffix);
        for ($i = 1; $i < $last; ++$i) {
            $segment = $this->literalSegments[$i];
            $position = strpos($name, $segment, $offset);
            if ($position === false) return false;
            $offset = $position + strlen($segment);
            if ($offset > $end) return false;
        }
        return true;
    }

    public function matches(string $name): bool
    {
        if ($this->literal !== null) {
            // Keep the same empty Unicode regex admission even for an
            // exact hit, so a constrained PCRE engine cannot turn a former
            // validation failure into success. Avoid code-point allocation.
            if (preg_match('//u', $name) !== 1) throw new InvalidOperationException('Backend yielded an invalid UTF-8 basename.');
            if ($this->literalSuffix === null) return $name === $this->literal;
            return strlen($name) >= $this->minimumLength
                && str_starts_with($name, $this->literal)
                && str_ends_with($name, $this->literalSuffix);
        }
        if ($this->literalSegments !== []) return $this->matchesLiteralRuns($name);
        $chars = preg_split('//u', $name, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) throw new InvalidOperationException('Backend yielded an invalid UTF-8 basename.');
        $length = count($chars);
        $count = count($this->tokens);
        if ($length < $this->minimumLength) return false;
        if ($this->lastStar < 0 && $length !== $count) return false;

        // Every token after the final star consumes exactly one code point.
        // Match that anchored suffix once instead of retrying it from every
        // preceding input position. The minimum length guarantees that the
        // suffix cannot overlap the fixed tokens preceding the final star.
        if ($this->lastStar >= 0) {
            while ($count > $this->lastStar + 1) {
                $suffixToken = $this->tokens[--$count];
                $suffixChar = $chars[--$length];
                if (!($suffixToken === '?' || $suffixToken === $suffixChar
                    || ($suffixToken instanceof \Closure && $suffixToken($suffixChar)))) return false;
            }
        }

        $i = $j = 0;
        $star = $resume = -1;
        // Only the most recent star needs to be revisited: an earlier match of
        // a fixed segment always leaves at least as much input for the rest.
        // No recursive or regular-expression backtracking is used.
        while ($i < $length) {
            $token = $this->tokens[$j] ?? null;
            if ($token === '*') {
                // The suffix has already matched. The final star absorbs
                // all remaining input without further retries.
                if ($j === $this->lastStar) return true;
                $star = $j++;
                $resume = $i;
            } elseif ($token === '?' || $token === $chars[$i] || ($token instanceof \Closure && $token($chars[$i]))) {
                ++$i;
                ++$j;
            } elseif ($star >= 0) {
                $j = $star + 1;
                $i = ++$resume;
            } else {
                return false;
            }
        }
        while ($j < $count && $this->tokens[$j] === '*') ++$j;
        return $j === $count;
    }
}
