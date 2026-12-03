<?php

declare(strict_types=1);

use Componenta\Filesystem\{BasenameGlob,PreviousBasenameGlob};

require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/tests/Fixtures/PreviousBasenameGlob.php';

$repetitions=7;
$cp=static fn(int $n):string=>json_decode(sprintf('"\\u%04x"',$n),true,512,JSON_THROW_ON_ERROR);
$pieces=[];
for($i=0;$i<256;++$i)$pieces[]=$cp(0x0400+3*$i).'-'.$cp(0x0401+3*$i);
$large='['.implode('',array_reverse($pieces)).']';
$cases=[
    'class.large.first'=>[$large,$cp(0x06fd),true,20000],
    'class.large.last'=>[$large,$cp(0x0400),true,20000],
    'class.large.miss'=>[$large,$cp(0x0402),false,20000],
    'extension'=>['*.txt','report.txt',true,30000],
    'extension.miss'=>['*.txt','report.png',false,30000],
    'bounds.unicode'=>['é**😀','é-long-😀',true,30000],
    'bounds.overlap'=>['é*é','é',false,30000],
    'literal'=>['report.txt','report.txt',true,30000],
    'literal.miss'=>['report.txt','report.png',false,30000],
    'prefix'=>['report-*','report-2026-12-04.txt',true,30000],
    'multi.star'=>['a*b*c*é.txt','a123b456c789é.txt',true,20000],
    'multi.miss'=>['a*b*c*é.txt','a123b456x789é.txt',false,20000],
    'unicode.class'=>['*[а-я][!x].txt','файл-жé.txt',true,20000],
    'suffix.long.hit'=>['*'.str_repeat('a',1024).'b',str_repeat('a',4095).'b',true,2],
    'suffix.long.miss'=>['*'.str_repeat('a',1024).'b',str_repeat('a',4096),false,2],
    'too.short'=>[str_repeat('?',64).'*','short',false,30000],
];
$report=[];
foreach($cases as $label=>[$pattern,$name,$expected,$iterations]){
    $old=PreviousBasenameGlob::compile($pattern);
    $new=BasenameGlob::compile($pattern);
    if($old->matches($name)!==$expected||$new->matches($name)!==$expected)throw new RuntimeException('Invalid fixture: '.$label);
    $samples=['previous'=>[],'current'=>[]];
    for($round=-1;$round<$repetitions;++$round){
        $variants=$round%2===0?['previous'=>$old,'current'=>$new]:['current'=>$new,'previous'=>$old];
        foreach($variants as $variant=>$glob){
            $hits=0;$start=hrtime(true);
            for($i=0;$i<$iterations;++$i) $hits+=(int)$glob->matches($name);
            $elapsed=(hrtime(true)-$start)/1e9;
            if($hits!==($expected?$iterations:0))throw new RuntimeException('Incorrect benchmark result.');
            if($round>=0)$samples[$variant][]=$elapsed;
        }
    }
    $medians=[];
    foreach($samples as $variant=>$times){
        sort($times,SORT_NUMERIC);$medians[$variant]=$times[intdiv(count($times),2)];
    }
    $report[$label]=['iterations'=>$iterations,'samplesSeconds'=>$samples,'medianSeconds'=>$medians];
    printf("GLOB BENCH %s: previous %.3f ms; current %.3f ms; speedup %.3fx\n",$label,1000*$medians['previous'],1000*$medians['current'],$medians['previous']/$medians['current']);
}
$output=dirname(__DIR__).'/.coverage';
if(!is_dir($output)&&!mkdir($output,0700))throw new RuntimeException('Cannot create report directory.');
$json=json_encode(['php'=>PHP_VERSION,'samplesPerCase'=>$repetitions,'cases'=>$report],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
if(file_put_contents($output.'/glob-benchmark.json',$json)!==strlen($json))throw new RuntimeException('Cannot save report.');
