<?php

declare(strict_types=1);

use Componenta\Filesystem\{FileIterator,FileReadMode,FileReadSourceInterface,StoragePath};
use Componenta\Filesystem\Exception\InvalidPathException;

require dirname(__DIR__).'/vendor/autoload.php';

/** Exact pre-optimization construction algorithm, kept only as a benchmark baseline. */
final class PreviousStoragePath
{
    public readonly string $value;
    public function __construct(string $value='')
    {
        if(strlen($value)>4096||preg_match('//u',$value)!==1){
            throw new InvalidPathException('Path must be valid UTF-8 and at most 4096 bytes.');
        }
        if($value!==''){
            foreach(explode('/',$value) as $segment)self::validateSegment($segment);
        }
        $this->value=$value;
    }
    public function join(string ...$segments):self
    {
        $length=strlen($this->value);
        foreach($segments as $segment){
            $separator=$length===0?0:1;
            if(strlen($segment)>4096-$length-$separator)throw new InvalidPathException('Path exceeds 4096 bytes.');
            self::validateSegment($segment);
            $length+=strlen($segment)+$separator;
        }
        if($segments===[])return $this;
        return new self(($this->value===''?'':$this->value.'/').implode('/',$segments));
    }
    private static function validateSegment(string $segment):void
    {
        if($segment===''||$segment==='.'||$segment==='..'
            ||str_contains($segment,'/')||str_contains($segment,'\\')
            ||str_contains($segment,':')||preg_match('/[\x00-\x1f\x7f]/',$segment)!==0){
            throw new InvalidPathException('Invalid storage path segment.');
        }
    }
}

/** Fresh repeated values, no I/O, allocation of file contents, or adapter work in the timed loop. */
final readonly class RepeatedFileSource implements FileReadSourceInterface
{
    public function __construct(private string $part,private int $count){}
    public function readLines(int $maxLineBytes,?int $maxBytes):iterable
    {
        for($i=0;$i<$this->count;++$i)yield $this->part;
    }
    public function readChunks(int $chunkSize,?int $maxBytes):iterable
    {
        for($i=0;$i<$this->count;++$i)yield $this->part;
    }
}

final readonly class PreviousFileIterator implements IteratorAggregate
{
    public function __construct(
        private FileReadSourceInterface $source,
        private FileReadMode $mode,
        private int $partSize,
        private ?int $maxBytes,
    ){}
    public function getIterator():Traversable
    {
        $source=match($this->mode){
            FileReadMode::Lines=>$this->source->readLines($this->partSize,$this->maxBytes),
            FileReadMode::Chunks=>$this->source->readChunks($this->partSize,$this->maxBytes),
        };
        foreach($source as $bytes)yield $bytes;
    }
}

/** The exact admission-loop behavior before inlining, for paired measurements. */
final readonly class HelperCheckedFileIterator implements IteratorAggregate
{
    public function __construct(
        private FileReadSourceInterface $source,
        private FileReadMode $mode,
        private int $partSize,
        private ?int $maxBytes,
    ){}
    public function getIterator():Traversable
    {
        $source=match($this->mode){
            FileReadMode::Lines=>$this->source->readLines($this->partSize,$this->maxBytes),
            FileReadMode::Chunks=>$this->source->readChunks($this->partSize,$this->maxBytes),
        };
        $remaining=$this->maxBytes;
        $maximum=$this->partSize;
        foreach($source as $bytes){
            $bytes=self::validatePart($bytes);
            $length=strlen($bytes);
            if($length>$maximum){
                if($this->mode===FileReadMode::Lines){
                    throw new \Componenta\Filesystem\Exception\SizeLimitExceededException('File source exceeded the line byte limit.');
                }
                throw new \Componenta\Filesystem\Exception\InvalidOperationException('File source yielded an oversized chunk.');
            }
            if($remaining!==null){
                if($length>$remaining)throw new \Componenta\Filesystem\Exception\SizeLimitExceededException('File source exceeded the total byte limit.');
                $remaining-=$length;
            }
            yield $bytes;
        }
    }
    private static function validatePart(mixed $bytes):string
    {
        if(!is_string($bytes)||$bytes===''){
            throw new \Componenta\Filesystem\Exception\InvalidOperationException('File source must yield nonempty binary strings.');
        }
        return $bytes;
    }
}

function collectStats(iterable $iterator):array
{
    $count=0;$bytes=0;$keySum=0;
    foreach($iterator as $key=>$part){
        ++$count;$bytes+=strlen($part);$keySum+=$key;
    }
    return [$count,$bytes,$keySum];
}

$repetitions=filter_var($argv[1]??'7',FILTER_VALIDATE_INT,['options'=>['min_range'=>3,'max_range'=>20]]);
if($repetitions===false)throw new InvalidArgumentException('Use 3 to 20 measured samples.');
$cases=[];
foreach([1,16,80,512] as $depth){
    $values=[];
    for($i=0;$i<128;++$i)$values[]=str_repeat('d/',$depth-1).'é-'.$i;
    $rounds=100;
    $expected=$rounds*array_sum(array_map(strlen(...),$values));
    foreach(['previous','current'] as $variant){
        $run=$variant==='previous'
            ?static function()use($values,$rounds):int{
                $bytes=0;
                for($i=0;$i<$rounds;++$i)foreach($values as $value)$bytes+=strlen((new PreviousStoragePath($value))->value);
                return $bytes;
            }
            :static function()use($values,$rounds):int{
                $bytes=0;
                for($i=0;$i<$rounds;++$i)foreach($values as $value)$bytes+=strlen((new StoragePath($value))->value);
                return $bytes;
            };
        $cases["path.$variant.depth$depth"]=['operations'=>count($values)*$rounds,'expected'=>$expected,'run'=>$run];
    }
}
foreach([1,16,80,512] as $depth){
    $base=$depth===1?'':rtrim(str_repeat('d/',$depth-1),'/');
    $values=[];for($i=0;$i<128;++$i)$values[]='é-'.$i;
    $rounds=100;
    $prefix=$base===''?'':$base.'/';
    $expected=$rounds*array_sum(array_map(static fn(string $name):int=>strlen($prefix.$name),$values));
    foreach(['previous'=>new PreviousStoragePath($base),'current'=>new StoragePath($base)] as $variant=>$parent){
        $cases["join.$variant.depth$depth"]=[
            'operations'=>count($values)*$rounds,'expected'=>$expected,
            'run'=>static function()use($parent,$values,$rounds):int{
                $bytes=0;
                for($i=0;$i<$rounds;++$i)foreach($values as $value)$bytes+=strlen($parent->join($value)->value);
                return $bytes;
            },
        ];
    }
}
foreach([[FileReadMode::Lines,64,100000],[FileReadMode::Lines,1024,100000],
    [FileReadMode::Chunks,1,100000],[FileReadMode::Chunks,65536,100000]] as [$mode,$size,$count]){
    $part=$mode===FileReadMode::Lines?str_repeat('x',$size-1)."\n":str_repeat("\0",$size);
    $source=new RepeatedFileSource($part,$count);
    foreach([null,$size*$count] as $limit){
        $expected=[$count,$size*$count,intdiv($count*($count-1),2)];
        $suffix=$mode->name.'.'.$size.'.'.($limit===null?'unlimited':'bounded');
        foreach([
            'previous'=>new PreviousFileIterator($source,$mode,$size,$limit),
            'checkedHelper'=>new HelperCheckedFileIterator($source,$mode,$size,$limit),
            'current'=>new FileIterator($source,$mode,$size,$size,$limit),
        ] as $variant=>$iterator){
            $cases['iterator.'.$variant.'.'.$suffix]=[
                'operations'=>$count,'expected'=>$expected,
                'run'=>static fn()=>collectStats($iterator),
            ];
        }
    }
}

$names=array_keys($cases);$samples=[];
for($round=-1;$round<$repetitions;++$round){
    $offset=($round+1)%count($names);
    foreach(array_merge(array_slice($names,$offset),array_slice($names,0,$offset)) as $name){
        $start=hrtime(true);
        $result=($cases[$name]['run'])();
        $elapsed=(hrtime(true)-$start)/1e9;
        if($result!==$cases[$name]['expected']||$elapsed<=0)throw new RuntimeException('Invalid benchmark result: '.$name);
        if($round>=0)$samples[$name][]=$elapsed;
    }
}
$report=['php'=>PHP_VERSION,'os'=>PHP_OS_FAMILY,'machine'=>php_uname('m'),
    'samplesPerCase'=>$repetitions,'warmupsPerCase'=>1,'xdebugMode'=>getenv('XDEBUG_MODE')?:null,
    'opcacheCli'=>ini_get('opcache.enable_cli'),'cases'=>[]];
foreach($names as $name){
    $values=$samples[$name];sort($values,SORT_NUMERIC);$n=count($values);
    $median=$n%2?$values[intdiv($n,2)]:($values[$n/2-1]+$values[$n/2])/2;
    $report['cases'][$name]=['operations'=>$cases[$name]['operations'],'samplesSeconds'=>$values,
        'medianSeconds'=>$median,'operationsPerSecond'=>$cases[$name]['operations']/$median];
    printf("CORE BENCH %s: median %.3f ms; %.1f ops/s\n",$name,1000*$median,$cases[$name]['operations']/$median);
}
$output=dirname(__DIR__).'/.coverage';
if(!is_dir($output)&&!mkdir($output,0700))throw new RuntimeException('Cannot create benchmark report directory.');
$json=json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
if(file_put_contents($output.'/core-benchmark.json',$json)!==strlen($json))throw new RuntimeException('Cannot save benchmark report.');
