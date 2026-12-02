<?php

declare(strict_types=1);

use Componenta\Filesystem\Tests\Tools\AutomaticMutations;

require __DIR__.'/AutomaticMutations.php';
$source=<<<'PHP'
<?php
// === && !
function sample($a,$b){
    $text='=== || ! >';
    return $a === $b && !$a || $a >= 1;
}
PHP;
$mutants=AutomaticMutations::inSource('src/example.php',$source);
$expected=['==='=>'!==','&&'=>'||','!'=>'','||'=>'&&','>='=>'>'];
$actual=[];
foreach($mutants as $m){
    $actual[$m['before']]=$m['after'];
    $changed=AutomaticMutations::apply($source,$m);
    if($changed===$source||substr($source,$m['offset'],strlen($m['before']))!==$m['before'])throw new RuntimeException('Invalid mutation offset.');
    if(substr($changed,0,$m['offset'])!==substr($source,0,$m['offset']))throw new RuntimeException('Changed prefix.');
    if(substr($changed,$m['offset']+strlen($m['after']))!==substr($source,$m['offset']+strlen($m['before'])))throw new RuntimeException('Changed suffix.');
    \PhpToken::tokenize($changed,TOKEN_PARSE);
}
if(count($mutants)!==5||$actual!==$expected||count(array_unique(array_column($mutants,'id')))!==5)throw new RuntimeException('Incorrect generated operators.');
$m=$mutants[0];
$suites=['a','b','c','d'];
$ordered=AutomaticMutations::orderedSuites($suites,['b'=>['src/example.php'=>[1=>true]],'d'=>['src/example.php'=>[$m['line']=>true]]],$m);
if($ordered!==['d','b','a','c'])throw new RuntimeException('Suite ordering must never omit tests.');
try{AutomaticMutations::apply('<?php ',$m);throw new LogicException('Expected stale mutation failure.');}
catch(RuntimeException $e){if(!str_starts_with($e->getMessage(),'Mutation source changed:'))throw $e;}
printf("PASS automatic mutation generation and exhaustive suite ordering\n");
