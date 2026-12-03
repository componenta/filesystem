<?php

declare(strict_types=1);

use Componenta\Filesystem\{DirectoryEntrySourceInterface, DirectoryInterface, DirectoryIterator,
    DirectoryTraversalMode, DirectoryTraversalOrder, FileInterface, FileIteratorInterface,
    PreviousDirectoryIterator, StoragePath};
use Psr\Http\Message\StreamInterface;

require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/tests/Fixtures/PreviousDirectoryIterator.php';

final class BenchFile implements FileInterface {
    public string $name {get=>$this->path->basename;}
    public ?string $extension {get=>null;}
    public ?DirectoryInterface $parent {get=>null;}
    public function __construct(public readonly StoragePath $path){}
    public function exists():bool{return true;}
    public function getIterator():FileIteratorInterface{throw new LogicException('Not used');}
    public function read(?int $maxBytes=null):string{throw new LogicException('Not used');}
    public function readStream():StreamInterface{throw new LogicException('Not used');}
}
final class BenchSource implements DirectoryEntrySourceInterface {
    public function __construct(private readonly array $entries){}
    public function entries(StoragePath $path):iterable{yield from $this->entries;}
}

$count=100000;
$entries=[];
for($i=0;$i<$count;++$i)$entries[]=new BenchFile(new StoragePath('f-'.$i));
$source=new BenchSource($entries);
$root=new StoragePath();
$report=[];
foreach(DirectoryTraversalOrder::cases() as $order){
    foreach([DirectoryTraversalMode::NonRecursive,DirectoryTraversalMode::Recursive] as $mode){
        $label=$order->name.'.'.$mode->name;
        $iterators=['previous'=>(new PreviousDirectoryIterator($source,$root))->withOrder($order)->withMode($mode)->withMaxDepth(1),
            'current'=>(new DirectoryIterator($source,$root))->withOrder($order)->withMode($mode)->withMaxDepth(1)];
        $samples=['previous'=>[],'current'=>[]];
        for($round=-1;$round<7;++$round){
            $variants=$round%2===0?$iterators:array_reverse($iterators,true);
            foreach($variants as $variant=>$it){
                $seen=0;$start=hrtime(true);
                foreach($it as $key=>$entry){
                    if($key!==$seen||$entry!==$entries[$seen])throw new RuntimeException('Entry/key mismatch.');
                    ++$seen;
                }
                $seconds=(hrtime(true)-$start)/1e9;
                if($seen!==$count)throw new RuntimeException('Incorrect traversal count.');
                if($round>=0)$samples[$variant][]=$seconds;
            }
        }
        $medians=[];
        foreach($samples as $variant=>$values){sort($values,SORT_NUMERIC);$medians[$variant]=$values[3];}
        $report[$label]=['entries'=>$count,'samplesSeconds'=>$samples,'medianSeconds'=>$medians];
        printf("DIRECT BENCH %s: previous %.3f ms; current %.3f ms; speedup %.3fx\n",$label,1000*$medians['previous'],1000*$medians['current'],$medians['previous']/$medians['current']);
    }
}
$output=dirname(__DIR__).'/.coverage';
if(!is_dir($output)&&!mkdir($output,0700))throw new RuntimeException('Cannot create report directory.');
$json=json_encode(['php'=>PHP_VERSION,'samplesPerCase'=>7,'cases'=>$report],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
if(file_put_contents($output.'/direct-traversal.json',$json)!==strlen($json))throw new RuntimeException('Cannot save report.');
