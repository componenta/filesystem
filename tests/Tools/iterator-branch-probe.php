<?php

declare(strict_types=1);

// Targeted reproducer matrix. No branch-coverage percentages are produced.
$root=realpath($argv[1]??getcwd());
if($root===false||!is_file($root.'/vendor/autoload.php')||!extension_loaded('xdebug')) {
    throw new RuntimeException('An installed package and Xdebug are required.');
}
$directory=sys_get_temp_dir().'/componenta-iterator-branch-'.bin2hex(random_bytes(12));
if(!mkdir($directory,0700))throw new RuntimeException('Cannot create private diagnostic directory.');
try{
    $ini="opcache.enable_cli=0\n".'auto_prepend_file="'.addcslashes(__DIR__.'/coverage-prepend.php',"\\\"")."\"\n";
    if(file_put_contents($directory.'/99-componenta-coverage.ini',$ini)!==strlen($ini))throw new RuntimeException('Cannot write diagnostic configuration.');
    $plain=getenv();
    foreach(['COMPONENTA_COVERAGE_ROOT','COMPONENTA_COVERAGE_DIRECTORY','COMPONENTA_COVERAGE_RUN','COMPONENTA_COVERAGE_BRANCHES','COMPONENTA_COVERAGE_FILTER'] as $name)unset($plain[$name]);
    $plain['XDEBUG_MODE']='off';
    $instrumented=$plain;
    $instrumented['PHP_INI_SCAN_DIR']=($plain['PHP_INI_SCAN_DIR']??'').PATH_SEPARATOR.$directory;
    $instrumented['XDEBUG_MODE']='coverage';
    $instrumented['COMPONENTA_COVERAGE_ROOT']=$root;
    $instrumented['COMPONENTA_COVERAGE_DIRECTORY']=$directory;
    $instrumented['COMPONENTA_COVERAGE_BRANCHES']='1';
    $cases=[
        'file-create','file-unstarted','file-lines','file-chunks','file-break','file-limits',
        'file-explicit-array','file-foreach','file-explicit-foreach','file-cursor',
        'directory-create','directory-unstarted','directory-direct','directory-dfs',
        'directory-explicit-array','directory-foreach','directory-explicit-foreach','directory-cursor',
        'directory-bfs','directory-break','directory-zero','directory-scan-limit','directory-filter',
    ];
    $report=['php'=>PHP_VERSION,'xdebug'=>phpversion('xdebug'),'kind'=>'iterator-instrumentation-reproducer','cases'=>[]];
    $failed=false;
    foreach($cases as $case){
        $scope=str_starts_with($case,'file-')?'src/FileIterator.php':'src/DirectoryIterator.php';
        foreach(['plain','instrumented'] as $kind){
            $env=$kind==='plain'?$plain:$instrumented;
            $env['COMPONENTA_COVERAGE_FILTER']=$root.'/'.$scope;
            $env['COMPONENTA_COVERAGE_RUN']=$case.'-'.$kind;
            $log=$directory.'/probe.log';
            $process=proc_open(['timeout','--kill-after=2s','30s',PHP_BINARY,__DIR__.'/iterator-branch-case.php',$case],
                [['file','/dev/null','r'],['file',$log,'w'],['redirect',1]],$pipes,$root,$env);
            if(!is_resource($process))throw new RuntimeException('Cannot launch diagnostic case.');
            $exit=proc_close($process);
            $output=file_get_contents($log);
            if($output===false)throw new RuntimeException('Cannot read diagnostic output.');
            $records=0;
            foreach(glob($directory.'/*.json')?:[] as $recordPath){
                $record=json_decode(file_get_contents($recordPath),true,512,JSON_THROW_ON_ERROR);
                if($record['run']===$env['COMPONENTA_COVERAGE_RUN'])++$records;
                unlink($recordPath);
            }
            $passed=$exit===0&&($kind==='plain'||$records===1)&&str_contains($output,"CHECKPOINT case completed\n");
            $failed=$failed||!$passed;
            $report['cases'][$case][$kind]=['exit'=>$exit,'records'=>$records,'passed'=>$passed,'output'=>substr($output,-1600)];
            printf("ITERATOR PROBE %s %s: exit=%d, records=%d, %s\n%s",$case,$kind,$exit,$records,$passed?'PASS':'FAIL',substr($output,-1600));
            if($kind==='plain'&&!$passed)throw new RuntimeException('Uninstrumented baseline failed: '.$case);
        }
    }
    $output=$root.'/.coverage';
    if(!is_dir($output)&&!mkdir($output,0700))throw new RuntimeException('Cannot create diagnostic report directory.');
    $json=json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
    if(file_put_contents($output.'/iterator-branch-probe.json',$json)!==strlen($json))throw new RuntimeException('Cannot save diagnostic report.');
    if($failed)throw new RuntimeException('Some iterator instrumentation cases failed; see report.');
}finally{
    foreach(glob($directory.'/*')?:[] as $file)unlink($file);
    rmdir($directory);
}
