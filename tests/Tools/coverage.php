<?php

declare(strict_types=1);

use Componenta\Filesystem\Tests\Tools\{BranchCoverageReport, CoverageReport};

require __DIR__.'/CoverageReport.php';
require __DIR__.'/BranchCoverageReport.php';
$branchMode = ($argv[2] ?? '') === '--branches';
if (isset($argv[2]) && !$branchMode) throw new RuntimeException('Unknown coverage option.');

$root = realpath($argv[1] ?? getcwd());
if ($root === false || !is_dir($root.'/src') || !is_file($root.'/vendor/autoload.php')) {
    throw new RuntimeException('Pass an installed package root.');
}
if (!extension_loaded('xdebug')) throw new RuntimeException('Install Xdebug before running coverage.');
$composer=json_decode(file_get_contents($root.'/composer.json'),true,512,JSON_THROW_ON_ERROR);
$scripts=(array)($composer['scripts']['test']??[]);
if ($scripts===[]) throw new RuntimeException('No test scripts configured.');
$commands=[];
$testDirectory=$root.DIRECTORY_SEPARATOR.'tests'.DIRECTORY_SEPARATOR;
foreach ($scripts as $script) {
    if (!is_string($script) || preg_match('~\A@php (tests/[a-zA-Z0-9_./-]+\.php)\z~D',$script,$m)!==1) {
        throw new RuntimeException('Unsupported test command: '.var_export($script,true));
    }
    $path=realpath($root.'/'.$m[1]);
    if ($path===false || !str_starts_with($path,$testDirectory) || !is_file($path)) {
        throw new RuntimeException('Invalid test script path.');
    }
    $commands[]=$path;
}
$directory=sys_get_temp_dir().'/componenta-coverage-'.bin2hex(random_bytes(12));
if (!mkdir($directory,0700)) throw new RuntimeException('Cannot create private coverage directory.');
try {
    // An empty path segment retains the compiled-in extension scan directory.
    // The ini setting and environment propagate to ordinary PHP CLI workers.
    $prepend=__DIR__.'/coverage-prepend.php';
    $ini="opcache.enable_cli=0\n".'auto_prepend_file="'.addcslashes($prepend,"\\\"")."\"\n";
    if (file_put_contents($directory.'/99-componenta-coverage.ini',$ini)===false) throw new RuntimeException('Cannot create coverage ini.');
    $environment=getenv();
    // A caller's diagnostic filter must never narrow a full coverage report.
    unset($environment['COMPONENTA_COVERAGE_FILTER']);
    $environment['PHP_INI_SCAN_DIR']=(getenv('PHP_INI_SCAN_DIR')===false?'':getenv('PHP_INI_SCAN_DIR')).PATH_SEPARATOR.$directory;
    $environment['XDEBUG_MODE']='coverage';
    $environment['COMPONENTA_COVERAGE_ROOT']=$root;
    $environment['COMPONENTA_COVERAGE_DIRECTORY']=$directory;
    $environment['COMPONENTA_COVERAGE_BRANCHES']=$branchMode?'1':'0';

    $runScript=static function(string $script,string $id) use ($environment,$root,$directory,$branchMode): array {
        $env=$environment;$env['COMPONENTA_COVERAGE_RUN']=$id;
        $command = $branchMode ? ['timeout','--kill-after=5s','180s',PHP_BINARY,$script] : [PHP_BINARY,$script];
        $process=proc_open($command,[STDIN,STDOUT,STDERR],$pipes,$root,$env);
        if (!is_resource($process)) throw new RuntimeException('Cannot launch coverage test.');
        $exit=proc_close($process);
        if ($exit!==0) throw new RuntimeException('Coverage test failed: '.$script.' ('.$exit.')');
        $found=false;$records=[];
        foreach (glob($directory.'/*.json')?:[] as $path) {
            $record=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
            if ($record['run']!==$id) continue;
            $records[]=$record;
            if ($record['script']===$script) $found=true;
            unlink($path);
        }
        if (!$found) throw new RuntimeException('Missing coverage from successful test process: '.$script);
        return $records;
    };
    $inventoryScript=realpath(__DIR__.'/coverage-inventory.php');
    if ($inventoryScript===false) throw new RuntimeException('Missing coverage inventory.');
    $inventories=$runScript($inventoryScript,'inventory');
    if (count($inventories)!==1) throw new RuntimeException('Expected exactly one inventory.');
    $observations=[];
    $suiteLines=[];
    foreach ($commands as $index=>$script) {
        $records=$runScript($script,'suite-'.$index);
        foreach ($records as $record) $observations[]=$record;
        // Useful for choosing the first suites to exercise a mutant. It is
        // advisory, never a proof that a different suite cannot execute it.
        $suite=str_replace(DIRECTORY_SEPARATOR,'/',substr($script,strlen($root)+1));
        $suiteLines[$suite]=[];
        foreach ($records as $record) {
            foreach ($record['lines'] as $file=>$lines) {
                foreach ($lines as $line=>$status) {
                    if ($status===1) $suiteLines[$suite][$file][$line]=true;
                }
            }
        }
    }
    $files=[];
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/src',FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile()&&$file->getExtension()==='php') {
            $files[]=str_replace(DIRECTORY_SEPARATOR,'/',substr($file->getRealPath(),strlen($root)+1));
        }
    }
    sort($files,SORT_STRING);
    $report=CoverageReport::build($files,$inventories[0]['lines'],array_column($observations,'lines'));
    $report['processes']=count($observations);
    $report['php']=PHP_VERSION;
    $report['xdebug']=phpversion('xdebug');
    $report['suiteHits']=$suiteLines;
    $percent=100*$report['covered']/$report['executable'];
    printf("COVERAGE total: %d/%d executable lines (%.2f%%), %d successful-shutdown process records\n",$report['covered'],$report['executable'],$percent,$report['processes']);
    foreach($report['files'] as $path=>$metrics) {
        if ($metrics['executable']===0) continue;
        printf("COVERAGE %s: %d/%d; uncovered: %s\n",$path,$metrics['covered'],$metrics['executable'],implode(',',$metrics['uncovered']));
    }
    $output=$root.'/.coverage';
    if (!is_dir($output)&&!mkdir($output,0700)) throw new RuntimeException('Cannot create report directory.');
    $lineOutput = $branchMode ? '/branch-lines.json' : '/lines.json';
    if (file_put_contents($output.$lineOutput,json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n")===false) {
        throw new RuntimeException('Cannot save coverage report.');
    }
    if ($branchMode) {
        $graph=BranchCoverageReport::build($files,$inventories[0]['branches'],array_column($observations,'branches'));
        $graph['testProfile']='branch-instrumented; core repetitive stress fixtures scaled down; ordinary tests retain full stress';
        $graph['php']=PHP_VERSION;
        $graph['xdebug']=phpversion('xdebug');
        $graph['processes']=count($observations);
        foreach (['blocks','decisionEdges'] as $metric) {
            $count=$graph[$metric];
            printf("BRANCH COVERAGE %s: %d/%d (%.2f%%)\n",$metric,$count['covered'],$count['total'],100*$count['covered']/$count['total']);
        }
        foreach ($graph['files'] as $path=>$metrics) {
            $count=$metrics['decisionEdges'];
            if ($count['total']>0) printf("BRANCH COVERAGE %s: %d/%d decision edges\n",$path,$count['covered'],$count['total']);
            foreach ($metrics['uncovered'] as $edge) {
                printf("BRANCH UNCOVERED %s:%d %s opcode=%d edge=%d successor=%d\n",
                    $path,$edge['line'],$edge['function'],$edge['opcode'],$edge['edge'],$edge['successor']);
            }
        }
        if(file_put_contents($output.'/branches.json',json_encode($graph,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n")===false){
            throw new RuntimeException('Cannot save branch coverage report.');
        }
    }
} finally {
    foreach(glob($directory.'/*')?:[] as $file) unlink($file);
    rmdir($directory);
}
