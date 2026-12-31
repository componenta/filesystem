<?php

declare(strict_types=1);

use Componenta\Filesystem\Tests\Tools\BranchCoverageReport;

require __DIR__.'/BranchCoverageReport.php';
$branch=static fn(int $hit,array $out,array $hits,int $op=0):array=>[
    'op_start'=>$op,'op_end'=>$op+1,'line_start'=>3,'line_end'=>4,'hit'=>$hit,'out'=>$out,'out_hit'=>$hits,
];
$inventory=['src/a.php'=>['f'=>[0=>$branch(1,[2,5],[1,1]),2=>$branch(1,[5],[1],2),5=>$branch(0,[],[],5)]]];
$one=['src/a.php'=>['f'=>[0=>$branch(1,[2,5],[1,0]),2=>$branch(1,[5],[1],2)]]];
$two=['src/a.php'=>['f'=>[0=>$branch(1,[2,5],[0,1])]]];
$report=BranchCoverageReport::build(['src/a.php','src/b.php'],$inventory,[$one]);
if($report['blocks']!==['covered'=>2,'total'=>3]||$report['decisionEdges']!==['covered'=>1,'total'=>2])throw new RuntimeException('Inventory hits must not be credited.');
if($report['files']['src/a.php']['uncovered']!==[['function'=>'f','opcode'=>0,'line'=>3,'successor'=>5,'edge'=>1]])throw new RuntimeException('Wrong missing edge.');
$report=BranchCoverageReport::build(['src/a.php'],$inventory,[$one,$two]);
if($report['decisionEdges']!==['covered'=>2,'total'=>2])throw new RuntimeException('Edge union failed.');
$bad=$two;$bad['src/a.php']['f'][0]['out']=[2,6];
try{BranchCoverageReport::build(['src/a.php'],$inventory,[$bad]);throw new LogicException('Expected graph mismatch');}
catch(RuntimeException $e){if(!str_starts_with($e->getMessage(),'Inconsistent Xdebug'))throw $e;}

// Different workers can compile the same control flow with different opcode offsets.
$shifted=['src/a.php'=>['f'=>[
    0=>$branch(1,[3,7],[0,1]),
    3=>$branch(0,[7],[0],3),
    7=>$branch(1,[],[],7),
]]];
$shifted['src/a.php']['f'][0]['op_end']=2;
$report=BranchCoverageReport::build(['src/a.php'],$inventory,[$one,$shifted]);
if($report['blocks']!==['covered'=>3,'total'=>3]||$report['decisionEdges']!==['covered'=>2,'total'=>2])throw new RuntimeException('Shifted blocks were counted twice.');
$longer=$inventory;
$longer['src/a.php']['f'][5]['op_end']=9;
$longer['src/a.php']['f'][5]['hit']=1;
if(BranchCoverageReport::build(['src/a.php'],$inventory,[$longer])!==$report)throw new RuntimeException('A longer final block changed the graph.');
foreach (['lines','target','exit','missing'] as $difference) {
    $changed=$shifted;
    if ($difference==='lines') $changed['src/a.php']['f'][3]['line_start']=4;
    if ($difference==='target') $changed['src/a.php']['f'][0]['out']=[7,3];
    if ($difference==='exit') $changed['src/a.php']['f'][3]['out']=[2147483645];
    if ($difference==='missing') $changed['src/a.php']['f'][3]['out']=[5];
    try { BranchCoverageReport::build(['src/a.php'],$inventory,[$changed]); throw new LogicException('Expected mismatch in '.$difference); }
    catch(RuntimeException $e){if(!str_starts_with($e->getMessage(),'Inconsistent Xdebug'))throw $e;}
}
printf("PASS branch coverage aggregation: inventory, edge union, opcode offsets, graph mismatch\n");
