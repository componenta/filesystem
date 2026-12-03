<?php

declare(strict_types=1);

use Componenta\Filesystem\{BasenameGlob,PreviousLiteralRunsGlob};

require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/Fixtures/PreviousLiteralRunsGlob.php';

$cases=[
    'single.star'=>['*.txt','report.txt',true,30000],
    'single.prefix'=>['report-*','report-2026-12-04.txt',true,30000],
    'multi.hit'=>['a*b*c*é.txt','a123b456c789é.txt',true,30000],
    'multi.miss'=>['a*b*c*é.txt','a123b456x789é.txt',false,30000],
    'multi.unicode'=>['*é*😀*é','starté中😀endé',true,30000],
    'multi.repeated'=>['*'.str_repeat('a*',40).'z',str_repeat('a',100).'z',true,10000],
    'middle.long.hit'=>['*'.str_repeat('a',1024).'b*z',str_repeat('a',4094).'bz',true,3],
    'middle.long.miss'=>['*'.str_repeat('a',1024).'b*z',str_repeat('a',4095).'z',false,3],
    'suffix.overlap'=>['*a*ab','xbab',false,30000],
    'generic.class'=>['*[а-я][!x].txt','файл-жé.txt',true,20000],
];
$report=[];
foreach($cases as $label=>[$pattern,$name,$expected,$iterations]){
    $old=PreviousLiteralRunsGlob::compile($pattern);$new=BasenameGlob::compile($pattern);
    if($old->matches($name)!==$expected||$new->matches($name)!==$expected)throw new RuntimeException('Invalid fixture: '.$label);
    $samples=['previous'=>[],'current'=>[]];
    for($round=-1;$round<7;++$round){
        $variants=$round%2===0?['previous'=>$old,'current'=>$new]:['current'=>$new,'previous'=>$old];
        foreach($variants as $variant=>$glob){
            $hits=0;$start=hrtime(true);
            for($i=0;$i<$iterations;++$i)$hits+=(int)$glob->matches($name);
            $elapsed=(hrtime(true)-$start)/1e9;
            if($hits!==($expected?$iterations:0))throw new RuntimeException('Incorrect result.');
            if($round>=0)$samples[$variant][]=$elapsed;
        }
    }
    $medians=[];foreach($samples as $variant=>$times){sort($times,SORT_NUMERIC);$medians[$variant]=$times[3];}
    $report[$label]=['iterations'=>$iterations,'samplesSeconds'=>$samples,'medianSeconds'=>$medians];
    printf("LITERAL RUNS BENCH %s: previous %.3f ms; current %.3f ms; speedup %.3fx\n",$label,1000*$medians['previous'],1000*$medians['current'],$medians['previous']/$medians['current']);
}
$output=dirname(__DIR__).'/.coverage';
if(!is_dir($output)&&!mkdir($output,0700))throw new RuntimeException('Cannot create report directory.');
$json=json_encode(['php'=>PHP_VERSION,'samplesPerCase'=>7,'cases'=>$report],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
if(file_put_contents($output.'/literal-runs.json',$json)!==strlen($json))throw new RuntimeException('Cannot save report.');
