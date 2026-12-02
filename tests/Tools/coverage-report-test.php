<?php

declare(strict_types=1);

use Componenta\Filesystem\Tests\Tools\CoverageReport;

require __DIR__.'/CoverageReport.php';
$report=CoverageReport::build(
    ['src/a.php','src/b.php','src/interface.php'],
    ['src/a.php'=>[1=>1,2=>-1,3=>-2,4=>-1],'src/b.php'=>[5=>1,6=>-1]],
    [
        ['src/a.php'=>[1=>-1,2=>1,4=>-1]],
        ['src/a.php'=>[2=>-1,3=>-2,4=>1],'src/b.php'=>[5=>-1,6=>1]],
    ],
);
$expected=['covered'=>3,'executable'=>5,'files'=>[
    'src/a.php'=>['covered'=>2,'executable'=>3,'uncovered'=>[1]],
    'src/b.php'=>['covered'=>1,'executable'=>2,'uncovered'=>[5]],
    'src/interface.php'=>['covered'=>0,'executable'=>0,'uncovered'=>[]],
]];
if ($expected!==$report) throw new RuntimeException('Invalid coverage aggregation.');
printf("PASS coverage aggregation: inventory-only lines remain uncovered, dead lines excluded, hits unioned\n");
