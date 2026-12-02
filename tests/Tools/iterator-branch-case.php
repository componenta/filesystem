<?php

declare(strict_types=1);

use Componenta\Filesystem\{DirectoryEntrySourceInterface,DirectoryInterface,DirectoryIterator,DirectoryTraversalMode,DirectoryTraversalOrder,FileInterface,FileIterator,FileReadMode,FileReadSourceInterface,StoragePath};
use Componenta\Filesystem\Exception\TraversalLimitExceededException;
use Psr\Http\Message\StreamInterface;

require dirname(__DIR__,2).'/vendor/autoload.php';

final class ProbeSource implements DirectoryEntrySourceInterface,FileReadSourceInterface
{
    public int $calls=0;
    public function entries(StoragePath $path): iterable {
        ++$this->calls;
        if($path->isRoot){
            yield new ProbeDirectory($this,new StoragePath('a'));
            yield new ProbeFile($this,new StoragePath('b'));
        }elseif($path->value==='a'){
            yield new ProbeFile($this,new StoragePath('a/c'));
        }
    }
    public function readLines(int $maxLineBytes,?int $maxBytes): iterable {
        ++$this->calls;yield 17=>"a\n";yield 29=>'b';
    }
    public function readChunks(int $chunkSize,?int $maxBytes): iterable {
        ++$this->calls;yield 99=>'ab';
    }
}
final class ProbeDirectory implements DirectoryInterface
{
    public string $name {get=>$this->path->basename;}
    public ?DirectoryInterface $parent {get=>$this->path->parent===null?null:new self($this->source,$this->path->parent);}
    public function __construct(private readonly ProbeSource $source,public readonly StoragePath $path){}
    public function exists():bool{return true;}
    public function getIterator():DirectoryIterator{return new DirectoryIterator($this->source,$this->path);}
    public function file(string $name):FileInterface{return new ProbeFile($this->source,$this->path->join($name));}
    public function directory(string $name):DirectoryInterface{return new self($this->source,$this->path->join($name));}
}
final class ProbeFile implements FileInterface
{
    public string $name {get=>$this->path->basename;}
    public ?string $extension {get=>$this->path->extension;}
    public ?DirectoryInterface $parent {get=>$this->path->parent===null?null:new ProbeDirectory($this->source,$this->path->parent);}
    public function __construct(private readonly ProbeSource $source,public readonly StoragePath $path){}
    public function exists():bool{return true;}
    public function getIterator():FileIterator{return new FileIterator($this->source);}
    public function read(?int $maxBytes=null):string{throw new LogicException('Not used');}
    public function readStream():StreamInterface{throw new LogicException('Not used');}
}
function verify(mixed $expected,mixed $actual):void {
    if($expected!==$actual)throw new RuntimeException(var_export([$expected,$actual],true));
}
function observedPaths(iterable $entries):array {
    return array_map(static fn($entry)=>$entry->path->value,iterator_to_array($entries,false));
}
function collectForeach(iterable $entries):array {
    $values=[];foreach($entries as $entry)$values[]=$entry;
    return $values;
}
function collectCursor(Generator $cursor):array {
    $values=[];$cursor->rewind();
    while($cursor->valid()){
        $values[]=$cursor->current();$cursor->next();
    }
    return $values;
}
function checkpoint(string $message):void {echo "CHECKPOINT ".$message."\n";fflush(STDOUT);}

$case=$argv[1]??throw new InvalidArgumentException('Missing case.');
$source=new ProbeSource();
$root=new StoragePath();
checkpoint('fixture created');
if(str_starts_with($case,'file-')){
    $iterator=new FileIterator($source);
    checkpoint('iterator created');
    switch($case){
        case 'file-create':
            verify(0,$source->calls);break;
        case 'file-unstarted':
            $g=$iterator->getIterator();checkpoint('generator created');
            verify(0,$source->calls);unset($g);checkpoint('generator disposed');
            verify(0,$source->calls);break;
        case 'file-lines':
            verify(["a\n",'b'],iterator_to_array($iterator,false));break;
        case 'file-explicit-array':
            verify(["a\n",'b'],iterator_to_array($iterator->getIterator(),false));break;
        case 'file-foreach':
            verify(["a\n",'b'],collectForeach($iterator));break;
        case 'file-explicit-foreach':
            verify(["a\n",'b'],collectForeach($iterator->getIterator()));break;
        case 'file-cursor':
            $g=$iterator->getIterator();verify(["a\n",'b'],collectCursor($g));break;
        case 'file-chunks':
            verify(['ab'],iterator_to_array($iterator->withMode(FileReadMode::Chunks),false));break;
        case 'file-break':
            $g=$iterator->getIterator();$g->rewind();checkpoint('generator suspended');
            verify("a\n",$g->current());unset($g);checkpoint('generator disposed');break;
        case 'file-limits':
            try{$iterator->withChunkSize(0);throw new LogicException('Expected invalid limit');}
            catch(InvalidArgumentException){}
            verify(0,$source->calls);break;
        default:throw new InvalidArgumentException('Unknown file case.');
    }
}elseif(str_starts_with($case,'directory-')){
    $iterator=new DirectoryIterator($source,$root);
    checkpoint('iterator created');
    switch($case){
        case 'directory-create':
            verify(0,$source->calls);break;
        case 'directory-unstarted':
            $g=$iterator->getIterator();checkpoint('generator created');
            verify(0,$source->calls);unset($g);checkpoint('generator disposed');
            verify(0,$source->calls);break;
        case 'directory-direct':
            verify(['a','b'],observedPaths($iterator));break;
        case 'directory-explicit-array':
            verify(['a','b'],observedPaths($iterator->getIterator()));break;
        case 'directory-foreach':
            verify(['a','b'],array_map(static fn($e)=>$e->path->value,collectForeach($iterator)));break;
        case 'directory-explicit-foreach':
            verify(['a','b'],array_map(static fn($e)=>$e->path->value,collectForeach($iterator->getIterator())));break;
        case 'directory-cursor':
            $g=$iterator->getIterator();verify(['a','b'],array_map(static fn($e)=>$e->path->value,collectCursor($g)));break;
        case 'directory-dfs':
            verify(['a','a/c','b'],observedPaths($iterator->withMode(DirectoryTraversalMode::Recursive)));break;
        case 'directory-bfs':
            verify(['a','b','a/c'],observedPaths($iterator->withMode(DirectoryTraversalMode::Recursive)->withOrder(DirectoryTraversalOrder::BreadthFirst)));break;
        case 'directory-break':
            $g=$iterator->withMode(DirectoryTraversalMode::Recursive)->getIterator();
            $g->rewind();$g->next();checkpoint('generator suspended');
            verify('a/c',$g->current()->path->value);unset($g);checkpoint('generator disposed');break;
        case 'directory-zero':
            verify([],observedPaths($iterator->withLimit(0)));verify(0,$source->calls);break;
        case 'directory-scan-limit':
            try{observedPaths($iterator->withScanLimit(1));throw new LogicException('Expected scan limit');}
            catch(TraversalLimitExceededException){}break;
        case 'directory-filter':
            verify(['a/c','b'],observedPaths($iterator->withMode(DirectoryTraversalMode::Recursive)->files()->filter(static fn(FileInterface $f):bool=>true)));break;
        default:throw new InvalidArgumentException('Unknown directory case.');
    }
}else{throw new InvalidArgumentException('Unknown iterator case.');}
checkpoint('case completed');
