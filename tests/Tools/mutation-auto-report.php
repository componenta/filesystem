<?php

declare(strict_types=1);

use Componenta\Filesystem\Tests\Tools\AutomaticMutations;
require __DIR__.'/AutomaticMutations.php';
$root=realpath($argv[1]??getcwd());
if($root===false)throw new RuntimeException('Invalid package root.');
$shards=filter_var($argv[2]??'1',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>32]]);
if($shards===false)throw new RuntimeException('Invalid shard count.');
$expected=AutomaticMutations::inventory($root);
$hash=AutomaticMutations::fingerprint($root,$expected);
$byId=[];
for($i=0;$i<$shards;++$i){
    $path=$root.'/.coverage/auto-mutations-'.$i.'.json';
    if(!is_file($path))throw new RuntimeException('Missing mutation shard '.$i);
    $report=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    if($report['inventoryHash']!==$hash||$report['generated']!==count($expected)||$report['index']!==$i||$report['shards']!==$shards)throw new RuntimeException('Incompatible mutation shard.');
    foreach($report['results']as $result){
        if(isset($byId[$result['id']]))throw new RuntimeException('Duplicate mutant result.');
        $byId[$result['id']]=$result;
    }
}
$results=[];
foreach($expected as $mutation){
    $result=$byId[$mutation['id']]??throw new RuntimeException('Missing mutant '.$mutation['id']);
    foreach($mutation as $key=>$value)if($result[$key]!==$value)throw new RuntimeException('Mutant descriptor mismatch.');
    if(!in_array($result['state'],['killed','runtime-error','survived','invalid','inconclusive'],true))throw new RuntimeException('Unknown mutant outcome.');
    $results[]=$result;
}
if(count($byId)!==count($results))throw new RuntimeException('Unexpected mutant result.');
$states=array_count_values(array_column($results,'state'));
$killed=$states['killed']??0;$survived=$states['survived']??0;$invalid=$states['invalid']??0;$inconclusive=$states['inconclusive']??0;
$valid=count($results)-$invalid;
if($valid===0)throw new RuntimeException('No valid generated mutants.');
$ratio=100*$killed/$valid;
$runtimeErrors=$states['runtime-error']??0;
$observedRejection=100*($killed+$runtimeErrors)/$valid;
printf("AUTO total: %d generated, %d killed, %d runtime-error, %d survived, %d invalid, %d inconclusive, %.2f%% conservative kill ratio, %.2f%% observed rejection\n",count($results),$killed,$runtimeErrors,$survived,$invalid,$inconclusive,$ratio,$observedRejection);
foreach($results as $result){
    if($result['state']!=='killed')printf("AUTO review %s %s -> %s: %s\n",$result['id'],$result['before'],$result['after'],$result['state']);
    if($result['state']==='inconclusive')foreach($result['uncertain'] as $issue){
        printf("AUTO uncertain %s %s exit %d: %s\n",$result['id'],$issue['suite'],$issue['exit'],str_replace("\n"," ",$issue['detail']));
    }
}
$report=['kind'=>'automatic-token-operators','operators'=>AutomaticMutations::operators(),'inventoryHash'=>$hash,'generated'=>count($results),'counts'=>$states,'conservativeKillRatio'=>$ratio,'observedRejectionRatio'=>$observedRejection,'results'=>$results];
$json=json_encode($report,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
if(file_put_contents($root.'/.coverage/automatic-mutations.json',$json)!==strlen($json))throw new RuntimeException('Cannot save aggregate report.');
