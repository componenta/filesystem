<?php

declare(strict_types=1);

// Loaded before each test script and its ordinary PHP CLI workers.
(static function (): void {
    $root = getenv('COMPONENTA_COVERAGE_ROOT');
    $directory = getenv('COMPONENTA_COVERAGE_DIRECTORY');
    if ($root === false || $directory === false) return;
    if (!function_exists('xdebug_start_code_coverage')) {
        throw new RuntimeException('Xdebug coverage is required.');
    }
    xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, [$root.'/src/']);
    xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE);
    if (!xdebug_code_coverage_started()) throw new RuntimeException('Xdebug coverage did not start.');

    $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
    $run = getenv('COMPONENTA_COVERAGE_RUN') ?: '';
    register_shutdown_function(static function () use ($root, $directory, $script, $run): void {
        $raw = xdebug_get_code_coverage();
        $lines = [];
        foreach ($raw as $path => $data) {
            if (str_starts_with($path, $root.'/src/')) {
                $lines[substr($path, strlen($root)+1)] = $data;
            }
        }
        $record = ['script'=>$script, 'run'=>$run, 'lines'=>$lines];
        $file = $directory.'/'.getmypid().'-'.bin2hex(random_bytes(6)).'.json';
        // A worker can be SIGKILLed while writing its shutdown report. Only
        // atomically published shards belong to the aggregate.
        $temporary = $file.'.part';
        $json = json_encode($record, JSON_THROW_ON_ERROR);
        if (file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $file)) {
            throw new RuntimeException('Cannot publish coverage shard.');
        }
    });
})();
