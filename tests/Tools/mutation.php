<?php

declare(strict_types=1);

// Targeted mutation probes, not a general mutation engine or an MSI estimate.
// Work on a private copy, never edit the caller's checkout.
$root=realpath($argv[1]??getcwd());
if ($root===false || !is_file($root.'/vendor/autoload.php')) throw new RuntimeException('An installed package root is required.');
$mutants=require $root.'/tests/mutations.php';
if (!is_array($mutants)||$mutants===[]) throw new RuntimeException('Empty mutation manifest.');
$work=sys_get_temp_dir().'/componenta-mutations-'.bin2hex(random_bytes(12));
if (!mkdir($work,0700)) throw new RuntimeException('Cannot create mutation workspace.');

$env=getenv();
foreach (['COMPONENTA_TEST_AUTOLOAD','COMPONENTA_TEST_FIXTURE','COMPONENTA_TEST_STREAM_FACTORY','COMPONENTA_COVERAGE_ROOT','COMPONENTA_COVERAGE_DIRECTORY','COMPONENTA_COVERAGE_RUN','COMPONENTA_COVERAGE_BRANCHES','COMPONENTA_COVERAGE_FILTER'] as $name) unset($env[$name]);
$env['XDEBUG_MODE']='off';

$run=static function(array $command,string $cwd) use ($env,$work):array {
    $log=$work.'/process.log';
    $process=proc_open($command,[['file','/dev/null','r'],['file',$log,'w'],['redirect',1]],$pipes,$cwd,$env);
    if (!is_resource($process)) throw new RuntimeException('Cannot launch mutation subprocess.');
    $exit=proc_close($process);
    $output=file_get_contents($log);
    if ($output===false) throw new RuntimeException('Cannot read mutation subprocess result.');
    return [$exit,$output];
};
$test=static function(string $script) use($run,$work):array {
    // Limit both hangs and failed worker cleanup; no timeout is counted as a kill.
    return $run(['timeout','--kill-after=3s','45s',PHP_BINARY,'-d','opcache.enable_cli=0',$script],$work);
};
$remove=static function(string $path) use (&$remove):void {
    if(is_link($path)||!is_dir($path)){unlink($path);return;}
    foreach(new FilesystemIterator($path,FilesystemIterator::SKIP_DOTS) as $entry)$remove($entry->getPathname());
    rmdir($path);
};
try {
    [$exit,$output]=$run(['cp','-a','--',$root.'/src',$root.'/tests',$root.'/vendor',$root.'/composer.json',$work],$root);
    if ($exit!==0) throw new RuntimeException('Cannot copy isolated mutation workspace: '.$output);
    // Reject source symlinks or dependencies pointing outside the isolated copy.
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($work,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $entry) {
        if (!$entry->isLink()) continue;
        $real=realpath($entry->getPathname());
        if ($real===false || !str_starts_with($real,$work.'/')) throw new RuntimeException('Mutation workspace contains an external symlink.');
    }
    $baselines=[];$ids=[];$results=[];
    foreach($mutants as $mutant){
        [$id,$relative,$before,$after,$suite]=$mutant;
        if(isset($ids[$id])||$before===''||$before===$after)throw new RuntimeException('Invalid mutation manifest entry: '.$id);
        $ids[$id]=true;
        $path=realpath($work.'/'.$relative);$script=realpath($work.'/'.$suite);
        if($path===false||!str_starts_with($path,$work.'/src/')||$script===false||!str_starts_with($script,$work.'/tests/')){
            throw new RuntimeException('Invalid mutation target or test: '.$id);
        }
        if(!isset($baselines[$script])){
            [$status,$log]=$test($script);
            if($status!==0)throw new RuntimeException('Baseline test failed: '.$suite."\n".$log);
            $baselines[$script]=true;
        }
        $original=file_get_contents($path);
        if($original===false)throw new RuntimeException('Cannot read mutation target: '.$id);
        // Match multiline manifest entries to the checkout without rewriting
        // any bytes outside the selected fragment.
        if(str_contains($original,"\r\n") && !str_contains(str_replace("\r\n",'',$original),"\n")){
            $before=str_replace("\n","\r\n",str_replace("\r\n","\n",$before));
            $after=str_replace("\n","\r\n",str_replace("\r\n","\n",$after));
        }
        if(substr_count($original,$before)!==1)throw new RuntimeException('Mutation anchor is not unique: '.$id);
        $changed=str_replace($before,$after,$original);
        try{
            if(file_put_contents($path,$changed)!==strlen($changed))throw new RuntimeException('Cannot write mutant.');
            [$lint,$lintLog]=$run([PHP_BINARY,'-l',$path],$work);
            if($lint!==0){
                $state='invalid';$detail=$lintLog;
            }else{
                [$status,$log]=$test($script);
                if($status===0){$state='survived';$detail='Test returned success.';}
                // These script suites signal assertion failures and unexpected
                // domain errors by uncaught exceptions. Infrastructure failures,
                // timeouts, parse errors and process signals are not test kills.
                elseif($status===255 && preg_match('/(?:PHP )?Fatal error:\s+Uncaught (?:RuntimeException|LogicException|InvalidArgumentException|TypeError|Componenta\\\\[^:\r\n]+):/',$log)===1){
                    $state='killed';$detail=$log;
                }else{$state='inconclusive';$detail='Exit '.$status."\n".$log;}
            }
        }finally{
            if(file_put_contents($path,$original)!==strlen($original))throw new RuntimeException('Cannot restore scratch source.');
        }
        $results[]=['id'=>$id,'file'=>$relative,'test'=>$suite,'state'=>$state,'detail'=>substr($detail,0,4000)];
        printf("MUTATION %s: %s (%s)\n",$id,$state,$suite);
    }
    $counts=array_count_values(array_column($results,'state'));
    printf("MUTATION total: %d killed, %d survived, %d invalid, %d inconclusive, %d selected\n",
        $counts['killed']??0,$counts['survived']??0,$counts['invalid']??0,$counts['inconclusive']??0,count($results));
    $output=$root.'/.coverage';
    if(!is_dir($output)&&!mkdir($output,0700))throw new RuntimeException('Cannot create report directory.');
    $json=json_encode(['kind'=>'targeted','counts'=>$counts,'mutations'=>$results],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
    if(file_put_contents($output.'/mutations.json',$json)!==strlen($json))throw new RuntimeException('Cannot write mutation report.');
    if(($counts['killed']??0)!==count($results))throw new RuntimeException('Some targeted mutations were not killed.');
}finally{$remove($work);}
