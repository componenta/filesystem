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
printf("PASS branch coverage aggregation: inventory, edge union, graph mismatch\n");
