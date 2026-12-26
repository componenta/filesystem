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
    $branchMode = getenv('COMPONENTA_COVERAGE_BRANCHES') === '1';
    $scope = getenv('COMPONENTA_COVERAGE_FILTER');
    $src = $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR;
    if ($scope !== false && (!$branchMode || !str_starts_with($scope,$src) || realpath($scope)!==$scope || !is_file($scope))) {
        throw new RuntimeException('Invalid diagnostic coverage file.');
    }
    xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, [$scope===false?$src:$scope]);
    xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE | ($branchMode ? XDEBUG_CC_BRANCH_CHECK : 0));
    if (!xdebug_code_coverage_started()) throw new RuntimeException('Xdebug coverage did not start.');

    $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
    $run = getenv('COMPONENTA_COVERAGE_RUN') ?: '';
    register_shutdown_function(static function () use ($root, $src, $directory, $script, $run, $branchMode): void {
        $raw = xdebug_get_code_coverage();
        $lines = [];
        $branches = [];
        foreach ($raw as $path => $data) {
            if (!str_starts_with($path, $src)) continue;
            $relative = str_replace(DIRECTORY_SEPARATOR,'/',substr($path, strlen($root)+1));
            if (!$branchMode) {
                $lines[$relative] = $data;
                continue;
            }
            $lines[$relative] = $data['lines'];
            // Keep graph information, not Xdebug's potentially huge path enumeration.
            foreach ($data['functions'] as $name => $function) {
                $branches[$relative][$name] = $function['branches'];
            }
        }
        $record = ['script'=>$script, 'run'=>$run, 'lines'=>$lines, 'branches'=>$branches];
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
