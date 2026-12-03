<?php

declare(strict_types=1);

// Selected behavioral faults in the core. One exact source replacement per run.
return [
    // The complete-path grammar is now the final admission guard even for
    // join(). Mutate that guard rather than a redundant earlier dot check.
    ['path-dotdot','src/StoragePath.php','\.{1,2}','\.{1}','tests/run.php'],
    ['path-length-boundary','src/StoragePath.php','strlen($value) > 4096','strlen($value) >= 4096','tests/run.php'],
    ['ancestor-segment-boundary','src/StoragePath.php',"\$this->value . '/'));","\$this->value));",'tests/run.php'],
    ['selection-intersection','src/DirectoryIterator.php','$copy->selection &= self::DIRECTORIES;','$copy->selection = self::DIRECTORIES;','tests/run.php'],
    ['scan-budget-off-by-one','src/DirectoryIterator.php','$scanned >= $this->scanLimit','$scanned > $this->scanLimit','tests/run.php'],
    ['pruning-disabled','src/DirectoryIterator.php','if (self::evaluate($pruner, $entry)) return false;','if (self::evaluate($pruner, $entry)) return true;','tests/run.php'],
    ['duplicate-tree-entry','src/DirectoryTreePlan.php',' || array_key_exists($key, $seen)',' /* duplicate accepted */','tests/run.php'],
    ['file-copy-overwrites','src/FileTransfer.php','WriteMode $mode = WriteMode::Create','WriteMode $mode = WriteMode::Upsert','tests/transfer.php'],
    ['file-move-skips-deletion','src/FileTransfer.php','$source->delete();','/* deletion skipped */','tests/transfer.php'],
    ['directory-move-skips-deletion','src/DirectoryTransfer.php','$source->deleteRecursively();','/* deletion skipped */','tests/transfer.php'],
    ['temporary-retry-off-by-one','src/TemporaryResource.php','$i < 8','$i < 7','tests/temporary.php'],
    ['temporary-repeat-delete','src/TemporaryResource.php','$this->lifecycle === TemporaryResourceState::Closed || $this->lifecycle === TemporaryResourceState::Released','$this->lifecycle === TemporaryResourceState::Released','tests/temporary.php'],
    ['temporary-path-binding','src/TemporaryResource.php','if (!$entry->path->equals($path))','if (false)','tests/temporary.php'],
    ['read-cleanup-primary','src/Exception/ReadCleanupException.php','previous: $closeFailure','previous: $readFailure','tests/transfer.php'],
    ['glob-single-code-point','src/BasenameGlob.php',"\$token === '?' || ",'','tests/glob.php'],
    ['glob-negation','src/BasenameGlob.php','if (strcmp($char, $first) >= 0 && strcmp($char, $last) <= 0) return !$negated;','if (strcmp($char, $first) >= 0 && strcmp($char, $last) <= 0) return $negated;','tests/glob.php'],
    ['glob-large-class-lower-bound','src/BasenameGlob.php','if (strcmp($char, $first) < 0) $high = $mid - 1;','if (strcmp($char, $first) <= 0) $high = $mid - 1;','tests/glob.php'],
    ['glob-large-class-upper-bound','src/BasenameGlob.php','elseif (strcmp($char, $last) > 0) $low = $mid + 1;','elseif (strcmp($char, $last) >= 0) $low = $mid + 1;','tests/glob.php'],
    ['glob-star-retry','src/BasenameGlob.php','$i = ++$resume;','return false;','tests/glob.php'],
    ['glob-minimum-length','src/BasenameGlob.php','$length < $this->minimumLength','$length <= $this->minimumLength','tests/glob.php'],
    ['glob-anchored-suffix','src/BasenameGlob.php','$suffixToken === $suffixChar','false','tests/glob.php'],
    ['glob-suffix-final-star','src/BasenameGlob.php','if ($j === $this->lastStar) return true;','if ($j === $this->lastStar) return false;','tests/glob.php'],
    ['glob-literal-validation','src/BasenameGlob.php',"if (preg_match('//u', \$name) !== 1) throw new InvalidOperationException('Backend yielded an invalid UTF-8 basename.');",'/* validation omitted */','tests/glob.php'],
    ['depth-first-cursor-advance','src/DirectoryIterator.php','if ($advance) $cursor->next();','if (!$advance) $cursor->next();','tests/run.php'],
    ['depth-first-parent-order','src/DirectoryIterator.php','$stack[$top][2] = true;','$cursor->next();','tests/run.php'],
    ['direct-child-parent-prefix','src/StoragePath.php','&& str_starts_with($this->value, $parent->value);',';','tests/run.php'],
    ['direct-child-root-rejection','src/StoragePath.php','if ($this->isRoot) return false;','/* root guard skipped */','tests/run.php'],
    ['unsupported-directory-entry','src/DirectoryIterator.php','(!$entry instanceof FileInterface && !$entry instanceof DirectoryInterface)','false','tests/run.php'],
    ['breadth-first-pruner','src/DirectoryIterator.php','if ($entry instanceof DirectoryInterface && ($maxDepth === null || $depth < $maxDepth) && $this->mayDescend($entry)) {','if ($entry instanceof DirectoryInterface && ($maxDepth === null || $depth < $maxDepth)) {','tests/run.php'],
    ['file-iterator-key-normalization','src/FileIterator.php','yield $bytes;','yield 99 => $bytes;','tests/run.php'],
    ['file-source-empty-part','src/FileIterator.php'," || \$bytes === ''",'','tests/run.php'],
    ['file-source-part-limit','src/FileIterator.php','$length > $maximum','$length > $maximum + 1','tests/run.php'],
    ['file-source-total-limit','src/FileIterator.php','$length > $remaining','$length > $remaining + 1','tests/run.php'],
    ['file-source-budget-charge','src/FileIterator.php','$remaining -= $length;','/* aggregate bytes not charged */','tests/run.php'],
    ['file-source-mode-limit','src/FileIterator.php','$this->mode === FileReadMode::Lines ? $this->maxLineBytes : $this->chunkSize','$this->mode === FileReadMode::Lines ? $this->chunkSize : $this->maxLineBytes','tests/run.php'],
    ['path-constructor-leading-slash','src/StoragePath.php',"str_starts_with(\$value, '/') || ",'','tests/run.php'],
    ['path-constructor-trailing-slash','src/StoragePath.php'," || str_ends_with(\$value, '/')",'','tests/run.php'],
    ['path-constructor-empty-component','src/StoragePath.php',"|| str_contains(\$value, '//')",'','tests/run.php'],
    ['join-reject-empty-segment','src/StoragePath.php',"\$segment === '' || ",'','tests/run.php'],
    ['join-reject-nested-segment','src/StoragePath.php'," || str_contains(\$segment, '/')",'','tests/run.php'],
];
