<?php

declare(strict_types=1);

namespace Componenta\Filesystem\Tests\Tools;

/**
 * Aggregate Xdebug opcode blocks and outgoing edges of branching blocks.
 * The inventory establishes executable graph structure, never test hits.
 */
final class BranchCoverageReport
{
    public static function build(array $files, array $inventory, array $observations): array
    {
        $graphs=array_fill_keys($files,[]);
        $merge=static function(array $map,bool $test) use (&$graphs):void {
            foreach($map as $file=>$functions){
                if(!array_key_exists($file,$graphs))throw new \RuntimeException('Unexpected branch file: '.$file);
                foreach($functions as $name=>$branches){
                    // CLI workers can emit different opcode offsets for the same
                    // blocks. Only align complete graphs, in instruction order.
                    // The source ranges and every successor must still agree.
                    $known=$graphs[$file][$name]??[];
                    $offsets=[];
                    if(count($known)===count($branches) && array_keys($known)!==array_keys($branches)){
                        ksort($branches,SORT_NUMERIC);
                        ksort($known,SORT_NUMERIC);
                        $offsets=array_combine(array_keys($branches),array_keys($known));
                    }
                    foreach($branches as $op=>$branch){
                        $out=$branch['out'];
                        if(!is_array($out)||!is_array($branch['out_hit'])||array_keys($out)!==array_keys($branch['out_hit'])){
                            throw new \RuntimeException('Invalid Xdebug successors.');
                        }
                        if($op!==$branch['op_start'])throw new \RuntimeException('Invalid Xdebug block key.');
                        if($offsets!==[]){
                            $op=$offsets[$op];
                            foreach($out as $edge=>$target){
                                if(isset($offsets[$target]))$out[$edge]=$offsets[$target];
                                elseif(isset($known[$target]))throw new \RuntimeException('Inconsistent Xdebug successor: '.$file.' '.$name.' '.$target);
                            }
                        }
                        // The length of a block in opcodes is not a control-flow property.
                        $shape=[$branch['line_start'],$branch['line_end'],$out];
                        if(isset($graphs[$file][$name][$op])){
                            $existing=&$graphs[$file][$name][$op];
                            if($existing['shape']!==$shape)throw new \RuntimeException('Inconsistent Xdebug branch graph: '.$file.' '.$name.' '.$op);
                        }else{
                            $graphs[$file][$name][$op]=['shape'=>$shape,'hit'=>false,'edges'=>array_fill_keys(array_keys($out),false)];
                            $existing=&$graphs[$file][$name][$op];
                        }
                        if($test){
                            $existing['hit']=$existing['hit']||$branch['hit']>0;
                            foreach($branch['out_hit'] as $edge=>$hit){
                                $existing['edges'][$edge]=$existing['edges'][$edge]||$hit>0;
                            }
                        }
                        unset($existing);
                    }
                }
            }
        };
        $merge($inventory,false);
        foreach($observations as $map)$merge($map,true);
        $zero=['covered'=>0,'total'=>0];
        $report=['blocks'=>$zero,'decisionEdges'=>$zero,'files'=>[]];
        foreach($graphs as $file=>$functions){
            $result=['blocks'=>$zero,'decisionEdges'=>$zero,'uncovered'=>[]];
            foreach($functions as $name=>$branches){
                foreach($branches as $op=>$branch){
                    [$first,,$out]=$branch['shape'];
                    ++$result['blocks']['total'];
                    $result['blocks']['covered']+=(int)$branch['hit'];
                    // Single unconditional successors are not decisions.
                    if(count($out)<2)continue;
                    foreach($out as $index=>$target){
                        ++$result['decisionEdges']['total'];
                        $result['decisionEdges']['covered']+=(int)$branch['edges'][$index];
                        if(!$branch['edges'][$index]){
                            $result['uncovered'][]=['function'=>$name,'opcode'=>$op,'line'=>$first,'successor'=>$target,'edge'=>$index];
                        }
                    }
                }
            }
            foreach(['blocks','decisionEdges'] as $metric){
                foreach(['covered','total'] as $field)$report[$metric][$field]+=$result[$metric][$field];
            }
            $report['files'][$file]=$result;
        }
        if($report['blocks']['total']===0||$report['decisionEdges']['total']===0)throw new \RuntimeException('No Xdebug branch graph recorded.');
        return $report;
    }
}
