<?php

declare(strict_types=1);

// Isolate Xdebug instrumentation failures by file in separate PHP processes.
// The output is a diagnostic, not a coverage percentage.
$root=realpath($argv[1]??getcwd());
if ($root===false || !is_file($root.'/vendor/autoload.php') || !extension_loaded('xdebug')) {
    throw new RuntimeException('An installed package and Xdebug are required.');
}
$composer=json_decode(file_get_contents($root.'/composer.json'),true,512,JSON_THROW_ON_ERROR);
$suites=[];
foreach ((array)($composer['scripts']['test']??[]) as $script) {
    if (!is_string($script)||preg_match('~\A@php (tests/[a-zA-Z0-9_./-]+\.php)\z~D',$script,$m)!==1) {
        throw new RuntimeException('Unsupported test command.');
    }
    $path=realpath($root.'/'.$m[1]);
    if ($path===false||!str_starts_with($path,$root.'/tests/')||!is_file($path)) throw new RuntimeException('Invalid suite path.');
    $suites[]=$path;
}
$directory=sys_get_temp_dir().'/componenta-branch-probe-'.bin2hex(random_bytes(12));
if (!mkdir($directory,0700)) throw new RuntimeException('Cannot create private diagnostic directory.');
try {
    $ini="opcache.enable_cli=0\n".'auto_prepend_file="'.addcslashes(__DIR__.'/coverage-prepend.php',"\\\"")."\"\n";
    if (file_put_contents($directory.'/99-componenta-coverage.ini',$ini)!==strlen($ini)) throw new RuntimeException('Cannot write diagnostic configuration.');
    $env=getenv();
    $env['PHP_INI_SCAN_DIR']=($env['PHP_INI_SCAN_DIR']??'').PATH_SEPARATOR.$directory;
    $env['XDEBUG_MODE']='coverage';
    $env['COMPONENTA_COVERAGE_ROOT']=$root;
    $env['COMPONENTA_COVERAGE_DIRECTORY']=$directory;
    $env['COMPONENTA_COVERAGE_BRANCHES']='1';
    $files=[];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/src',FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile()&&$file->getExtension()==='php') $files[]=$file->getPathname();
    }
    sort($files,SORT_STRING);
    if ($files===[]||$suites===[]) throw new RuntimeException('No files or suites.');
    $inventory=realpath(__DIR__.'/coverage-inventory.php');
    if ($inventory===false) throw new RuntimeException('Missing inventory.');
    $scripts=[$inventory,...$suites];
    $report=['php'=>PHP_VERSION,'xdebug'=>phpversion('xdebug'),'kind'=>'isolated-branch-instrumentation-probe','files'=>[]];
    $failed=false;
    foreach ($files as $index=>$file) {
        $scope=substr($file,strlen($root)+1);
        $env['COMPONENTA_COVERAGE_FILTER']=$file;
        $results=[];
        foreach ($scripts as $suiteIndex=>$script) {
            $id='probe-'.$index.'-'.$suiteIndex;
            $env['COMPONENTA_COVERAGE_RUN']=$id;
            $log=$directory.'/probe.log';
            $process=proc_open(['timeout','--kill-after=2s','30s',PHP_BINARY,$script],
                [['file','/dev/null','r'],['file',$log,'w'],['redirect',1]],$pipes,$root,$env);
            if(!is_resource($process))throw new RuntimeException('Cannot launch diagnostic process.');
            $exit=proc_close($process);
            $found=false;$blocks=0;$hits=0;$scopeMismatch=false;
            foreach(glob($directory.'/*.json')?:[] as $recordPath) {
                $record=json_decode(file_get_contents($recordPath),true,512,JSON_THROW_ON_ERROR);
                if($record['run']===$id) {
                    if($record['script']===$script)$found=true;
                    foreach ($record['branches'] as $relative=>$functions) {
                        if ($relative!==$scope) {$scopeMismatch=true;continue;}
                        foreach ($functions as $branches) foreach($branches as $block) {
                            ++$blocks;
                            if($block['hit']>0)++$hits;
                        }
                    }
                }
                unlink($recordPath);
            }
            $output=file_get_contents($log);
            if($output===false)throw new RuntimeException('Cannot read diagnostic output.');
            $status=$exit===0&&$found&&!$scopeMismatch?'passed':'failed';
            if($status==='failed') {
                $failed=true;
                printf("BRANCH PROBE FAILURE %s %s exit=%d shard=%s scope=%s\n%s\n",$scope,basename($script),$exit,$found?'yes':'no',$scopeMismatch?'wrong':'ok',substr($output,-1600));
            }
            $results[]=['suite'=>substr($script,strlen($root)+1),'exit'=>$exit,'shard'=>$found,'scopeMismatch'=>$scopeMismatch,'blocks'=>$blocks,'observedHits'=>$hits,'status'=>$status,'diagnostic'=>$status==='failed'?substr($output,-1600):null];
            // If inventory itself crashes, the other suites still help localize
            // whether compilation or execution is responsible.
        }
        $report['files'][$scope]=$results;
        printf("BRANCH PROBE %s: %d/%d subprocesses passed\n",$scope,count(array_filter($results,static fn(array $r):bool=>$r['status']==='passed')),count($results));
    }
    $output=$root.'/.coverage';
    if (!is_dir($output)&&!mkdir($output,0700))throw new RuntimeException('Cannot create report directory.');
    $json=json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
    if(file_put_contents($output.'/branch-probe.json',$json)!==strlen($json))throw new RuntimeException('Cannot save diagnostic report.');
    if ($failed) throw new RuntimeException('One or more scoped Xdebug subprocesses failed. See branch-probe.json.');
} finally {
    foreach(glob($directory.'/*')?:[] as $file)unlink($file);
    rmdir($directory);
}
