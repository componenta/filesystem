<?php

declare(strict_types=1);

// Compile every production PHP file, including classes never loaded by tests.
// This process supplies denominator data only; its hits are not test hits.
$root = getenv('COMPONENTA_COVERAGE_ROOT');
if ($root === false) throw new RuntimeException('Missing coverage root.');
require $root.'/vendor/autoload.php';
$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/src', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') $files[] = $file->getPathname();
}
sort($files, SORT_STRING);
foreach ($files as $file) require_once $file;
if (!xdebug_code_coverage_started()) throw new RuntimeException('Inventory was not instrumented.');
printf("Coverage inventory: %d source files compiled\n",count($files));
