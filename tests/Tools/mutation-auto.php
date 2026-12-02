<?php

declare(strict_types=1);

use Componenta\Filesystem\Tests\Tools\AutomaticMutations;

require __DIR__.'/AutomaticMutations.php';

$root=realpath($argv[1]??getcwd());
if($root===false||!is_file($root.'/vendor/autoload.php'))throw new RuntimeException('An installed package root is required.');
$shard=$argv[2]??'0/1';
if(preg_match('~\A([0-9]+)/([1-9][0-9]*)\z~D',$shard,$m)!==1||(int)$m[1]>=(int)$m[2]||(int)$m[2]>32)throw new RuntimeException('Invalid mutation shard.');
[$index,$count]=[(int)$m[1],(int)$m[2]];
$inventory=AutomaticMutations::inventory($root);
if($inventory===[])throw new RuntimeException('No supported source operators found.');
$inventoryHash=AutomaticMutations::fingerprint($root,$inventory);
$mutants=array_values(array_filter($inventory,static fn(array $m,int $i):bool=>$i%$count===$index,ARRAY_FILTER_USE_BOTH));

$composer=json_decode(file_get_contents($root.'/composer.json'),true,512,JSON_THROW_ON_ERROR);
$suites=[];
foreach((array)($composer['scripts']['test']??[]) as $script){
    if(!is_string($script)||preg_match('~\A@php (tests/[a-zA-Z0-9_./-]+\.php)\z~D',$script,$m)!==1)throw new RuntimeException('Unsupported test command.');
    $path=realpath($root.'/'.$m[1]);
    if($path===false||!str_starts_with($path,$root.'/tests/')||!is_file($path))throw new RuntimeException('Invalid test path.');
    $suites[]=$m[1];
}
$suites=array_values(array_unique($suites));
if($suites===[])throw new RuntimeException('No test suites configured.');
$suiteHits=[];
if(is_file($root.'/.coverage/lines.json')){
    $coverage=json_decode(file_get_contents($root.'/.coverage/lines.json'),true,512,JSON_THROW_ON_ERROR);
    $suiteHits=$coverage['suiteHits']??[];
}

$work=sys_get_temp_dir().'/componenta-auto-mutations-'.bin2hex(random_bytes(12));
if(!mkdir($work,0700))throw new RuntimeException('Cannot create private workspace.');
if(!mkdir($work.'/tmp',0700)){rmdir($work);throw new RuntimeException('Cannot isolate test temporary files.');}
$env=getenv();
foreach(['COMPONENTA_TEST_AUTOLOAD','COMPONENTA_TEST_FIXTURE','COMPONENTA_TEST_STREAM_FACTORY','COMPONENTA_COVERAGE_ROOT','COMPONENTA_COVERAGE_DIRECTORY','COMPONENTA_COVERAGE_RUN','COMPONENTA_COVERAGE_BRANCHES','COMPONENTA_COVERAGE_FILTER'] as $name)unset($env[$name]);
$env['XDEBUG_MODE']='off';
$env['TMPDIR']=$work.'/tmp';
$run=static function(array $command,string $cwd)use($env,$work):array {
    $log=$work.'/process.log';
    $process=proc_open($command,[['file','/dev/null','r'],['file',$log,'w'],['redirect',1]],$pipes,$cwd,$env);
    if(!is_resource($process))throw new RuntimeException('Cannot launch mutation process.');
    $status=proc_close($process);
    $output=file_get_contents($log);
    if($output===false)throw new RuntimeException('Cannot read mutation output.');
    return [$status,$output];
};
$test=static fn(string $suite):array=>$run(['timeout','--kill-after=2s','15s',PHP_BINARY,'-d','opcache.enable_cli=0',$suite],$work);
$remove=static function(string $path)use(&$remove):void{
    if(is_link($path)||!is_dir($path)){unlink($path);return;}
    foreach(new FilesystemIterator($path,FilesystemIterator::SKIP_DOTS)as $entry)$remove($entry->getPathname());
    rmdir($path);
};

try{
    [$status,$log]=$run(['cp','-a','--',$root.'/src',$root.'/tests',$root.'/vendor',$root.'/composer.json',$work],$root);
    if($status!==0)throw new RuntimeException('Cannot isolate mutation workspace: '.$log);
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($work,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST)as $entry){
        if(!$entry->isLink())continue;
        $real=realpath($entry->getPathname());
        if($real===false||!str_starts_with($real,$work.'/'))throw new RuntimeException('External dependency symlink in mutation workspace.');
    }
    foreach($suites as $suite){
        [$status,$log]=$test($suite);
        if($status!==0)throw new RuntimeException('Baseline failed: '.$suite."\n".$log);
    }
    printf("AUTO shard %d/%d: baseline %d suites; %d of %d generated mutants\n",$index,$count,count($suites),count($mutants),count($inventory));
    $results=[];
    foreach($mutants as $mutation){
        $path=$work.'/'.$mutation['file'];
        $original=file_get_contents($path);
        if($original===false)throw new RuntimeException('Cannot read scratch source.');
        $changed=AutomaticMutations::apply($original,$mutation);
        $state='survived';$detail='';$killer=null;$attempted=0;$uncertain=[];$runtimeFailure=null;
        try{
            if(file_put_contents($path,$changed)!==strlen($changed))throw new RuntimeException('Cannot write mutant.');
            [$lint,$log]=$run([PHP_BINARY,'-l',$path],$work);
            if($lint!==0){$state='invalid';$detail=$log;}
            else{
                // Coverage affects only priority, never exclusion. A mutant
                // survives only after every configured suite returns success.
                foreach(AutomaticMutations::orderedSuites($suites,$suiteHits,$mutation)as $suite){
                    ++$attempted;
                    [$status,$log]=$test($suite);
                    $outcome=AutomaticMutations::classify($status,$log);
                    if($outcome==='passed')continue;
                    if($outcome==='killed'){
                        $state='killed';$killer=$suite;$detail=$log;
                        break;
                    }
                    if($outcome==='runtime-error'){
                        $runtimeFailure??=['suite'=>$suite,'detail'=>$log];
                        // Another suite may still provide an explicit rejection.
                        continue;
                    }
                    $uncertain[]=['suite'=>$suite,'exit'=>$status,'detail'=>substr($log,0,500)];
                }
                if($state!=='killed'){
                    if($runtimeFailure!==null){
                        $state='runtime-error';$killer=$runtimeFailure['suite'];$detail=$runtimeFailure['detail'];
                    }elseif($uncertain!==[])$state='inconclusive';
                }
            }
        }finally{
            if(file_put_contents($path,$original)!==strlen($original))throw new RuntimeException('Cannot restore scratch source.');
        }
        $results[]=$mutation+['state'=>$state,'killer'=>$killer,'attempted'=>$attempted,'detail'=>substr($detail,0,1500),'uncertain'=>$uncertain];
        printf("AUTO %s %s -> %s: %s (%d suites)\n",$mutation['id'],$mutation['before'],$mutation['after'],$state,$attempted);
    }
    $output=$root.'/.coverage';
    if(!is_dir($output)&&!@mkdir($output,0700)&&!is_dir($output))throw new RuntimeException('Cannot create report directory.');
    $report=['kind'=>'automatic-token-operators','operators'=>AutomaticMutations::operators(),'inventoryHash'=>$inventoryHash,'generated'=>count($inventory),'index'=>$index,'shards'=>$count,'results'=>$results];
    $json=json_encode($report,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
    if(file_put_contents($output.'/auto-mutations-'.$index.'.json',$json)!==strlen($json))throw new RuntimeException('Cannot save shard report.');
    $states=array_count_values(array_column($results,'state'));
    printf("AUTO shard %d/%d total: %d killed, %d runtime-error, %d survived, %d invalid, %d inconclusive\n",$index,$count,$states['killed']??0,$states['runtime-error']??0,$states['survived']??0,$states['invalid']??0,$states['inconclusive']??0);
}finally{$remove($work);}
