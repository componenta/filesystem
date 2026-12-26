<?php

declare(strict_types=1);

use Componenta\Filesystem\{DirectoryEntrySourceInterface, DirectoryInterface, DirectoryIterator, DirectoryIteratorInterface, DirectoryTraversalMode as Mode, DirectoryTraversalOrder as Order, FileInterface, FileIterator, FileReadMode, FileReadSourceInterface, FilesystemEntryInterface, StoragePath};
use Componenta\Filesystem\Exception\{DirectoryNotEmptyException, EntryNotFoundException, EntryTypeMismatchException, FilesystemExceptionInterface, InvalidOperationException, InvalidPathException, TraversalLimitExceededException};
use Psr\Http\Message\StreamInterface;

error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
require getenv('COMPONENTA_TEST_AUTOLOAD') ?: dirname(__DIR__).'/vendor/autoload.php';
$checks = 0;
function same(mixed $expected, mixed $actual): void {
    ++$GLOBALS['checks'];
    if ($expected !== $actual) throw new RuntimeException(var_export([$expected, $actual], true));
}
function fails(string $type, callable $call): void {
    ++$GLOBALS['checks'];
    try { $call(); } catch (Throwable $e) {
        if ($e instanceof $type) return;
        throw new RuntimeException('Expected '.$type.', got '.$e::class, previous:$e);
    }
    throw new RuntimeException('Expected '.$type);
}

// Backends may report different failures through the shared exception contract.
foreach ([DirectoryNotEmptyException::class, EntryNotFoundException::class, EntryTypeMismatchException::class] as $type) {
    $cause = new RuntimeException('Backend failure');
    $failure = new $type('Requested operation failed', previous: $cause);
    try {
        throw $failure;
    } catch (FilesystemExceptionInterface $caught) {
        same($type, $caught::class);
        same($cause, $caught->getPrevious());
        same('Requested operation failed', $caught->getMessage());
    }
}

/** Collect identical values in both modes; avoid an Xdebug-only C-level aggregate crash. */
function collectValues(iterable $entries): array {
    if (getenv('COMPONENTA_COVERAGE_BRANCHES') !== '1') return iterator_to_array($entries, false);
    // Resolve nested IteratorAggregate wrappers explicitly only in the
    // diagnostic profile (FileInterface returns a FileIterator aggregate).
    while ($entries instanceof IteratorAggregate) $entries=$entries->getIterator();
    $values = [];
    foreach ($entries as $value) $values[] = $value;
    return $values;
}
function paths(iterable $entries): array {
    return array_map(static fn(FilesystemEntryInterface $e) => $e->path->value, collectValues($entries));
}
final class Source implements DirectoryEntrySourceInterface, FileReadSourceInterface {
    public int $calls = 0;
    public array $tree = ['' => ['a/' ,'b'], 'a' => ['a/c']];
    public function entries(StoragePath $path): iterable {
        ++$this->calls;
        foreach ($this->tree[$path->value] ?? [] as $child) {
            yield str_ends_with($child, '/') ? new Dir($this, new StoragePath(substr($child, 0, -1))) : new File($this, new StoragePath($child));
        }
    }
    public function readLines(int $maxLineBytes, ?int $maxBytes): iterable { ++$this->calls; yield 17 => "a\n"; yield 29 => 'b'; }
    public function readChunks(int $chunkSize, ?int $maxBytes): iterable { ++$this->calls; yield 99 => 'ab'; }
}
final class Dir implements DirectoryInterface {
    public string $name { get => $this->path->basename; }
    public ?DirectoryInterface $parent { get => $this->path->parent === null ? null : new self($this->source, $this->path->parent); }
    public function __construct(private readonly Source $source, public readonly StoragePath $path) {}
    public function exists(): bool { return true; }
    public function getIterator(): DirectoryIterator { return new DirectoryIterator($this->source, $this->path); }
    public function file(string $name): FileInterface { return new File($this->source, $this->path->join($name)); }
    public function directory(string $name): DirectoryInterface { return new self($this->source, $this->path->join($name)); }
}
final class File implements FileInterface {
    public string $name { get => $this->path->basename; }
    public ?string $extension { get => $this->path->extension; }
    public ?DirectoryInterface $parent { get => $this->path->parent === null ? null : new Dir($this->source, $this->path->parent); }
    public function __construct(private readonly Source $source, public readonly StoragePath $path) {}
    public function exists(): bool { return true; }
    public function getIterator(): FileIterator { return new FileIterator($this->source); }
    public function read(?int $maxBytes = null): string { throw new LogicException('Not used'); }
    public function readStream(): StreamInterface { throw new LogicException('Not used'); }
}
$root = new StoragePath();
same(true, $root->isRoot); same(null, $root->parent); same(0, $root->depth);
$p = $root->join('one', 'файл.txt'); same('one/файл.txt', $p->value); same('txt', $p->extension); same(2, $p->depth); same('one', $p->parent->value); same('файл.txt', $p->basename); same(true, $root->isAncestorOf($p)); same(false, $p->isAncestorOf($p));
same(true, unserialize(serialize($p))->equals($p));
foreach (['/a', 'a/', 'a//b', '../x', 'a/../b', './a', 'a\\b', 'C:x', 'php://temp', "a\0b", "a\x7fb", "\xff", str_repeat('x', 4097)] as $bad) fails(InvalidPathException::class, static fn() => new StoragePath($bad));
foreach (['', '.', '..', 'a/b', '\\x', 'x:y', "\0", "\xff"] as $bad) fails(InvalidPathException::class, static fn() => $p->join($bad));
// Compare whole-path validation against the original segment-by-segment
// grammar, independently of the new regular expression. Include raw bytes,
// Unicode, punctuation, exact limits and multi-segment boundary cases.
$oldPathAccepts=static function(string $value):bool {
    if(strlen($value)>4096||preg_match('//u',$value)!==1)return false;
    if($value==='')return true;
    foreach(explode('/',$value) as $segment){
        if($segment===''||$segment==='.'||$segment==='..'
            ||str_contains($segment,'/')||str_contains($segment,'\\')
            ||str_contains($segment,':')||preg_match('/[\x00-\x1f\x7f]/',$segment)!==0)return false;
    }
    return true;
};
$pathCases=['','/','a/','/a','a//b','a/.','a/..','./a','../a','a/./b','a/../b',
    '.a','a.','..a','a..','...','a/.../b','a/b.','a/.b','a/b..','a/b\\c','a/b:c',
    '0','0/0','é/😀','é/😀',str_repeat('x',4096),str_repeat('x',4097),
    str_repeat('d/',2047).'xx',str_repeat('d/',2048).'x',"\xff","a\0b","a/\x7f"];
foreach(range(0,255) as $byte)$pathCases[]='p/'.chr($byte).'/q';
mt_srand(74219);
$atoms=['a','b','0','.','..','...','/','//','\\',':',"\0","\x1f","\x7f",'é','😀',"\xff",' '];
// Repeated oracle checks add no distinct source decision cases under
// Xdebug path tracking. Keep the explicit boundaries and a smaller sample
// there; ordinary and mutation runs retain all 3,000 generated cases.
$pathSamples=getenv('COMPONENTA_COVERAGE_BRANCHES')==='1'?128:3000;
for($i=0;$i<$pathSamples;++$i){
    $value='';
    for($j=mt_rand(0,16);$j>0;--$j)$value.=$atoms[mt_rand(0,count($atoms)-1)];
    $pathCases[]=$value;
}
foreach($pathCases as $value){
    $accepted=true;
    try{$validated=new StoragePath($value);same($value,$validated->value);}
    catch(InvalidPathException){$accepted=false;}
    same($oldPathAccepts($value),$accepted);
}
if(getenv('COMPONENTA_COVERAGE_BRANCHES')==='1')echo "BRANCH PROFILE: path error precedence\n";
// Check failure precedence independently of the production whole-path
// expression, including malformed UTF-8 mixed with invalid path segments.
$pathOutcome=static function(string $value):array{
    try{return ['ok',(new StoragePath($value))->value];}
    catch(Throwable $e){return ['error',$e::class,$e->getMessage()];}
};
$precedenceCases=getenv('COMPONENTA_COVERAGE_BRANCHES')==='1'
    ?['','a','a/','../a',"/\xff","\0",str_repeat('x',4097)]
    :$pathCases;
foreach($precedenceCases as $value){
    $expected=$oldPathAccepts($value)
        ?['ok',$value]
        :['error',InvalidPathException::class,strlen($value)>4096||preg_match('//u',$value)!==1
            ?'Path must be valid UTF-8 and at most 4096 bytes.'
            :'Invalid storage path segment.'];
    same($expected,$pathOutcome($value));
}
$oldPcreLimit=ini_get('pcre.backtrack_limit');
if(getenv('COMPONENTA_COVERAGE_BRANCHES')==='1'){
    echo "BRANCH PROFILE: PCRE configuration-changing probes run in ordinary/line/mutation suites only\n";
}elseif($oldPcreLimit!==false){
    try{
        foreach(['0','1','5','100'] as $limit){
            if(ini_set('pcre.backtrack_limit',$limit)===false)continue;
            foreach(['','a','a/b','a//b','é/😀','../x',"/\xff"] as $value){
                // Under restricted PCRE budgets, UTF-8 admission can itself
                // fail even for valid text. Its failure must not be hidden.
                if(preg_match('//u',$value)!==1){
                    same(['error',InvalidPathException::class,'Path must be valid UTF-8 and at most 4096 bytes.'],$pathOutcome($value));
                }
            }
        }
    }finally{ini_set('pcre.backtrack_limit',$oldPcreLimit);}
}
if(getenv('COMPONENTA_COVERAGE_BRANCHES')==='1')echo "BRANCH PROFILE: join\n";
// Compare joined paths to the previous two-stage grammar, including the
// segment-local restrictions that full-path validation cannot recover.
$joinCases=[[],[''],['a/b'],['.'],['..'],['a',''],['a','b/c'],['é','😀'],['...','0'],
    ["\xff"],["\0"],['a\\b'],['x:y'],[str_repeat('x',4096)],[str_repeat('x',4097)],['x',str_repeat('y',4094)]];
for($i=0;$i<($pathSamples===128?64:1000);++$i){
    $segments=[];
    for($j=mt_rand(0,5);$j>0;--$j)$segments[]=$pathCases[mt_rand(0,count($pathCases)-1)];
    $joinCases[]=$segments;
}
foreach(['','base','é/0'] as $base){
    $parent=new StoragePath($base);
    same($parent,$parent->join());
    foreach($joinCases as $segments){
        $expected=$segments===[]?$base:($base===''?'':$base.'/').implode('/',$segments);
        $accept=$oldPathAccepts($expected);
        foreach($segments as $segment){
            if($segment===''||str_contains($segment,'/')||!$oldPathAccepts($segment)){
                $accept=false;break;
            }
        }
        try{
            $result=$parent->join(...$segments);
            if(!$accept)throw new RuntimeException('Invalid segments accepted: '.bin2hex($expected));
            same($expected,$result->value);
        }catch(InvalidPathException){
            same(false,$accept);
        }
    }
}
same(4096, strlen((new StoragePath(str_repeat('x',4094)))->join('y')->value));
fails(InvalidPathException::class, static fn() => (new StoragePath(str_repeat('x',4095)))->join('y'));
$class = StoragePath::class;
fails(InvalidPathException::class, static fn() => unserialize('O:'.strlen($class).':"'.$class.'":1:{s:5:"value";s:4:"../x";}'));
if(getenv('COMPONENTA_COVERAGE_BRANCHES')==='1')echo "BRANCH PROFILE: directory traversal\n";
$source = new Source(); $dir = new Dir($source, $root); $it = $dir->getIterator(); $pending = $it->getIterator(); same(0, $source->calls); unset($pending);
// Check cursor progress with a bounded number of next() calls before any
// full collection. A non-progressing traversal must fail an assertion, not
// exhaust memory or reach the mutation runner's timeout.
if(getenv('COMPONENTA_COVERAGE_BRANCHES')==='1')echo "BRANCH PROFILE: recursive cursor probe\n";
$probe=$it->withMode(Mode::Recursive)->getIterator();
if(getenv('COMPONENTA_COVERAGE_BRANCHES')==='1')echo "BRANCH PROFILE: recursive cursor rewind\n";
$probe->rewind();same(true,$probe->valid());same('a',$probe->current()->path->value);
if(getenv('COMPONENTA_COVERAGE_BRANCHES')==='1')echo "BRANCH PROFILE: recursive cursor first next\n";
$probe->next();same(true,$probe->valid());same('a/c',$probe->current()->path->value);
if(getenv('COMPONENTA_COVERAGE_BRANCHES')==='1')echo "BRANCH PROFILE: recursive cursor second next\n";
$probe->next();same(true,$probe->valid());same('b',$probe->current()->path->value);
$probe->next();same(false,$probe->valid());unset($probe);
if(getenv('COMPONENTA_COVERAGE_BRANCHES')==='1')echo "BRANCH PROFILE: direct cursor\n";
same(['a','b'], paths($dir));
if(getenv('COMPONENTA_COVERAGE_BRANCHES')==='1')echo "BRANCH PROFILE: recursive collection\n";
$recursive = $it->withMode(Mode::Recursive);
same(['a','a/c','b'], paths($recursive)); same(['a','b','a/c'], paths($recursive->withOrder(Order::BreadthFirst))); same(['a','b'], paths($recursive->withMaxDepth(1))); same([], paths($recursive->withMaxDepth(0))); same(['a','b'], paths($recursive->withMaxDepth(0)->withMode(Mode::NonRecursive))); same(Mode::NonRecursive, $it->mode);
same(['a/c','b'], paths($recursive->files())); same(['a'], paths($recursive->directories())); same([], paths($recursive->files()->directories())); same(['a/c'], paths($recursive->files()->matching('c'))); same(['b'], paths($recursive->files()->prune(static fn(DirectoryInterface $d): bool => $d->name === 'a')));
same(['a/c','b'], paths($recursive->files()->filter(static function (FileInterface &$f) use ($dir): bool { $f = $dir->file('other'); return true; })));
same([], paths($recursive->withLimit(0))); same(['a/c'], paths($recursive->files()->withLimit(1)->withScanLimit(2))); fails(TraversalLimitExceededException::class, static fn() => paths($recursive->files()->withLimit(1)->withScanLimit(1))); fails(TraversalLimitExceededException::class, static fn() => paths($recursive->withScanLimit(2))); same(paths($recursive), paths($recursive->withScanLimit(3)));
fails(InvalidArgumentException::class, static fn() => $recursive->matching('a/*')); fails(InvalidArgumentException::class, static fn() => $recursive->withMaxDepth(-1));
$source->tree[''] = ['a/b']; fails(InvalidOperationException::class, static fn() => paths($it));
if(getenv('COMPONENTA_COVERAGE_BRANCHES')==='1')echo "BRANCH PROFILE: file iterator\n";
$file = $dir->file('b'); $fi = $file->getIterator(); $before = $source->calls; $pending = $fi->getIterator(); same($before, $source->calls);
same([0=>"a\n",1=>'b'], iterator_to_array($pending)); same(["a\n",'b'], collectValues($file)); same(['ab'], collectValues($fi->withMode(FileReadMode::Chunks))); same(FileReadMode::Lines,$fi->mode); same(65536,$fi->chunkSize); same(2,$fi->withChunkSize(2)->chunkSize); fails(InvalidArgumentException::class,static fn()=>$fi->withChunkSize(0)); fails(InvalidArgumentException::class,static fn()=>$fi->withMaxBytes(-1)); fails(InvalidArgumentException::class,static fn()=>$fi->withMaxLineBytes(0));
if(getenv('COMPONENTA_COVERAGE_BRANCHES')==='1')echo "BRANCH PROFILE: directory import plan\n";
// A portable plan includes the destination root and every logical descendant.
$source->tree = ['' => ['a/', '0'], 'a' => ['a/c']];
$plan = \Componenta\Filesystem\DirectoryTreePlan::build($dir, new StoragePath('target'), 4);
same(['target','target/a','target/0','target/a/c'], array_map(static fn(array $item) => $item[0]->value, $plan));
same([true,true,false,false],array_map(static fn(array $item) => $item[1] === true,$plan));
fails(TraversalLimitExceededException::class,static fn()=>\Componenta\Filesystem\DirectoryTreePlan::build($dir,new StoragePath('target'),3));
fails(InvalidOperationException::class,static fn()=>\Componenta\Filesystem\DirectoryTreePlan::build($dir,new StoragePath()));
fails(InvalidArgumentException::class,static fn()=>\Componenta\Filesystem\DirectoryTreePlan::validateLimits(0,null));
fails(InvalidArgumentException::class,static fn()=>\Componenta\Filesystem\DirectoryTreePlan::validateLimits(null,-1));
$source->tree = ['' => ['a','a']];
fails(InvalidOperationException::class,static fn()=>\Componenta\Filesystem\DirectoryTreePlan::build($dir,new StoragePath('target')));
$source->tree = ['' => ['b/c']];
fails(InvalidOperationException::class,static fn()=>\Componenta\Filesystem\DirectoryTreePlan::build($dir,new StoragePath('target')));
$source->tree = ['' => ['a']];
fails(InvalidPathException::class,static fn()=>\Componenta\Filesystem\DirectoryTreePlan::build($dir,new StoragePath(str_repeat('x',4095))));
$source->tree = ['a' => ['a/0','a/empty/'], 'a/empty' => []];
$plan = \Componenta\Filesystem\DirectoryTreePlan::build(new Dir($source,new StoragePath('a')),new StoragePath('b'),3);
same(['b','b/0','b/empty'],array_map(static fn(array $item)=>$item[0]->value,$plan));
$directoryMetadata = new \Componenta\Filesystem\DirectoryMetadata(new DateTimeImmutable('2026-01-02T03:04:05.123456+05:00'));
same('2026-01-01 22:04:05.123456 UTC',$directoryMetadata->createdAt?->format('Y-m-d H:i:s.u T'));
same(null,$directoryMetadata->modifiedAt);same(null,$directoryMetadata->accessedAt);
// A serialized path is untrusted input even when its declared property is typed.
foreach (['O:'.strlen($class).':"'.$class.'":0:{}','O:'.strlen($class).':"'.$class.'":1:{s:5:"value";i:1;}'] as $invalid) {
    $actual=null;
    try{unserialize($invalid);}catch(Throwable $e){$actual=$e::class;}
    same(InvalidPathException::class,$actual);
}
same('one/файл.txt',(string)$p);
same(null,(new StoragePath('.env'))->extension);
same(null,(new StoragePath('file.'))->extension);
same('gz',(new StoragePath('file.tar.gz'))->extension);
same($p,$p->join());
same(false,(new StoragePath('one'))->isAncestorOf(new StoragePath('one-two')));
// The allocation-free direct-parent check is equivalent to constructing
// and validating the parent value, including root, numeric and Unicode names.
$relations=['','a','ab','a/b','ab/b','a/b/c','0','0/0','0/1','é','é/😀','é','é/😀',str_repeat('x',4096),str_repeat('x',4094).'/y'];
foreach ($relations as $childValue) {
    $child=new StoragePath($childValue);
    foreach ($relations as $parentValue) {
        $parent=new StoragePath($parentValue);
        same($child->parent?->equals($parent)??false,$child->isDirectChildOf($parent));
    }
}
// Distinguish each independent validation condition and its exact boundary.
foreach (['',str_repeat('x',4097),'a/b','a\\b',"a\0b"] as $badPattern) {
    fails(InvalidArgumentException::class,static fn()=>$it->matching($badPattern));
}
same($it->mode,$it->matching(str_repeat('x',4096))->mode);
$source->tree=[''=>['a/','b'],'a'=>['a/c/'],'a/c'=>['a/c/d']];
foreach([Order::DepthFirst,Order::BreadthFirst] as $order){
    $ordered=$it->withMode(Mode::Recursive)->withOrder($order);
    same(['a','b'],paths($ordered->withMaxDepth(1)));
    $expected=$order===Order::DepthFirst?['a','a/c','b']:['a','b','a/c'];
    same($expected,paths($ordered->withMaxDepth(2)));
}
// Check compositional selection, lazy callback ordering and resettable
// limits for both traversal orders, not only the default DFS.
$source->tree=[''=>['a/','b'],'a'=>['a/c/','a/f'],'a/c'=>['a/c/g']];
foreach ([Order::DepthFirst,Order::BreadthFirst] as $order) {
    $ordered=$it->withMode(Mode::Recursive)->withOrder($order);
    $expected=$order===Order::DepthFirst?['a','a/c','a/c/g','a/f','b']:['a','b','a/c','a/f','a/c/g'];
    same($expected,paths($ordered->withMaxDepth(1)->withMaxDepth(null)->withLimit(1)->withLimit(null)->withScanLimit(1)->withScanLimit(null)));
    fails(InvalidArgumentException::class,static fn()=>$ordered->withLimit(-1));
    fails(InvalidArgumentException::class,static fn()=>$ordered->withScanLimit(-1));
    fails(TraversalLimitExceededException::class,static fn()=>paths($ordered->withScanLimit(0)));
    $calls=$source->calls;
    same([],paths($ordered->withLimit(0)->withScanLimit(0)));same($calls,$source->calls);
    $visited=[];
    $pruned=$ordered->prune(static function(DirectoryInterface $d)use(&$visited):bool{$visited[]='first:'.$d->name;return false;})
        ->prune(static function(DirectoryInterface $d)use(&$visited):bool{$visited[]='second:'.$d->name;return $d->name==='a';})
        ->prune(static function(DirectoryInterface $d)use(&$visited):bool{$visited[]='unexpected:'.$d->name;return false;});
    same(['a','b'],paths($pruned));same(['first:a','second:a'],$visited);
    $filtered=[];
    $only=$ordered->files()->filter(static fn(FileInterface $f):bool=>$f->name!=='b')
        ->filter(static function(FileInterface $f)use(&$filtered):bool{$filtered[]=$f->name;return $f->name==='f';});
    same(['a/f'],paths($only));same($order===Order::DepthFirst?['g','f']:['f','g'],$filtered);
}
$source->tree=[''=>[]];
same([],paths($it->withScanLimit(0)));

// Deep DFS is iterative and preserves lazy preorder without prefetching a
// sibling before its preceding directory's subtree. Build only a linear chain
// plus one sibling at each level, to exercise suspended cursor ownership.
$source->tree = [];
$chain = '';
// Xdebug branch instrumentation also tracks execution paths. Repeating
// identical transitions hundreds of levels deep can dominate its runtime.
// Keep the identical preorder/budget/pruning assertions at a smaller depth
// only in branch diagnostics; normal, mutation and line-coverage runs use 600.
$levels = getenv('COMPONENTA_COVERAGE_BRANCHES') === '1' ? 32 : 600;
if ($levels !== 600) printf("BRANCH PROFILE: DFS fixture depth %d (ordinary stress: 600)\n", $levels);
$preorder = [];
$siblings = [];
for ($i = 0; $i < $levels; ++$i) {
    $child = $chain === '' ? 'd' : $chain.'/d';
    $sibling = $chain === '' ? 's' : $chain.'/s';
    $source->tree[$chain] = [$child.'/', $sibling];
    $preorder[] = $child;
    $siblings[] = $sibling;
    $chain = $child;
}
$source->tree[$chain] = [];
$deep = $it->withMode(Mode::Recursive);
$startCalls = $source->calls;
same(array_slice($preorder,0,10),paths($deep->withLimit(10)));
same(10,$source->calls-$startCalls);
same(array_merge($preorder,array_reverse($siblings)),paths($deep));
same(array_slice($preorder,0,20),paths($deep->withLimit(20)->withScanLimit(20)));
fails(TraversalLimitExceededException::class,static fn()=>paths($deep->withScanLimit(20)));
$visited=[];
$pruned=$deep->prune(static function(DirectoryInterface $entry)use(&$visited):bool{
    $visited[]=$entry->path->value;return $entry->path->depth===3;
});
same(array_merge(array_slice($preorder,0,3),array_reverse(array_slice($siblings,0,3))),paths($pruned));
same(array_slice($preorder,0,3),$visited);
// A malformed sibling must not be inspected before the first subtree.
$source->tree = [''=>['a/','wrong/nested'],'a'=>['a/first']];
same(['a','a/first'],paths($deep->withLimit(2)));
fails(InvalidOperationException::class,static fn()=>paths($deep));
// A file iterator must forward the active limits, preserve independent
// configuration and normalize sparse/duplicate source keys.
$readProbe=new class implements FileReadSourceInterface {
    public array $calls=[];
    public bool $empty=false;
    public function readLines(int $maxLineBytes,?int $maxBytes):iterable {
        $this->calls[]=['lines',$maxLineBytes,$maxBytes];
        if(!$this->empty){yield 5=>"a\n";yield 5=>'b';}
    }
    public function readChunks(int $chunkSize,?int $maxBytes):iterable {
        $this->calls[]=['chunks',$chunkSize,$maxBytes];
        if(!$this->empty){yield 99=>'ab';}
    }
};
$lineIterator=(new FileIterator($readProbe))->withMaxLineBytes(2)->withMaxBytes(3);
$chunkIterator=$lineIterator->withMode(FileReadMode::Chunks)->withChunkSize(2)->withMaxBytes(null);
$unstarted=$lineIterator->getIterator();same([],$readProbe->calls);unset($unstarted);
same(["a\n",'b'],iterator_to_array($lineIterator->getIterator()));
same(['ab'],iterator_to_array($chunkIterator->getIterator()));
same(["a\n",'b'],iterator_to_array($lineIterator->getIterator()));
same([['lines',2,3],['chunks',2,null],['lines',2,3]],$readProbe->calls);
$readProbe->empty=true;
same([],iterator_to_array($lineIterator->getIterator()));
same([],iterator_to_array($chunkIterator->getIterator()));
same([['lines',2,3],['chunks',2,null]],array_slice($readProbe->calls,-2));
// Third-party sources can violate iterable PHPDoc contracts or ignore
// the supplied budget. The facade must not expose invalid or excess values.
$invalidSource=new class implements FileReadSourceInterface {
    public array $parts=[];
    public int $calls=0;
    public int $closed=0;
    public ?Throwable $failure=null;
    private function emit():Generator {
        ++$this->calls;
        try {
            foreach($this->parts as $part) yield 99=>$part;
            if($this->failure!==null)throw $this->failure;
        } finally {++$this->closed;}
    }
    public function readLines(int $maxLineBytes,?int $maxBytes):iterable {return $this->emit();}
    public function readChunks(int $chunkSize,?int $maxBytes):iterable {return $this->emit();}
};
foreach([FileReadMode::Lines,FileReadMode::Chunks] as $readMode){
    $configured=(new FileIterator($invalidSource))->withMode($readMode)->withMaxLineBytes(2)->withChunkSize(2)->withMaxBytes(3);
    $invalidSource->parts=["a\n",'b'];
    same(["a\n",'b'],collectValues($configured));
    same(["a\n",'b'],collectValues($configured));
    foreach([null,false,0,[],new stdClass(),''] as $bad){
        $invalidSource->parts=['x',$bad];
        $cursor=$configured->getIterator();
        $cursor->rewind();same('x',$cursor->current());
        $before=$invalidSource->closed;
        fails(InvalidOperationException::class,static fn()=>$cursor->next());
        same($before+1,$invalidSource->closed);same(false,$cursor->valid());
    }
    $invalidSource->parts=['xxx'];
    fails($readMode===FileReadMode::Lines?\Componenta\Filesystem\Exception\SizeLimitExceededException::class:InvalidOperationException::class,static fn()=>collectValues($configured));
    $invalidSource->parts=['ab','cd'];
    $cursor=$configured->getIterator();$cursor->rewind();same('ab',$cursor->current());
    fails(\Componenta\Filesystem\Exception\SizeLimitExceededException::class,static fn()=>$cursor->next());
    same(false,$cursor->valid());
    same(['ab','cd'],collectValues($configured->withMaxBytes(null)));
    same(['ab','cd'],collectValues($configured->withMaxBytes(4)));
    fails(\Componenta\Filesystem\Exception\SizeLimitExceededException::class,static fn()=>collectValues($configured->withMaxBytes(0)));
    $invalidSource->parts=[];same([],collectValues($configured->withMaxBytes(0)));
    $invalidSource->parts=['x'];$invalidSource->failure=new RuntimeException('source failure');
    $cursor=$configured->getIterator();$cursor->rewind();same('x',$cursor->current());
    $actual=null;
    try{$cursor->next();}catch(Throwable $e){$actual=$e;}
    same($invalidSource->failure,$actual);
    $invalidSource->failure=null;
    $invalidSource->parts=['x','y'];
    $before=$invalidSource->closed;
    $cursor=$configured->getIterator();$cursor->rewind();same('x',$cursor->current());unset($cursor);
    same($before+1,$invalidSource->closed);
}
// Independent deterministic oracle for valid prefixes and failure precedence.
// Test bounded/unbounded reads with backend-emitted nonstrings, zero bytes,
// empty strings, exact limits and simultaneous part/aggregate violations.
$oracleParts=['0',"\0", "x\n", 'abc', 'abcd', '', null, false, 0, []];
mt_srand(621483);
foreach ([FileReadMode::Lines,FileReadMode::Chunks] as $oracleMode) {
    for ($case=0;$case<120;++$case) {
        $partLimit=mt_rand(1,4);
        $budget=[null,0,1,2,3,4,7][mt_rand(0,6)];
        $parts=[];
        for ($i=0,$n=mt_rand(0,5);$i<$n;++$i) $parts[]=$oracleParts[mt_rand(0,count($oracleParts)-1)];
        $expected=[];$expectedFailure=null;$used=0;
        foreach ($parts as $part) {
            if (!is_string($part)||strlen($part)===0) {
                $expectedFailure=InvalidOperationException::class;break;
            }
            if (strlen($part)>$partLimit) {
                $expectedFailure=$oracleMode===FileReadMode::Lines
                    ?\Componenta\Filesystem\Exception\SizeLimitExceededException::class
                    :InvalidOperationException::class;
                break;
            }
            if ($budget!==null&&$used+strlen($part)>$budget) {
                $expectedFailure=\Componenta\Filesystem\Exception\SizeLimitExceededException::class;break;
            }
            $expected[]=$part;$used+=strlen($part);
        }
        $invalidSource->parts=$parts;
        $cursor=(new FileIterator($invalidSource))->withMode($oracleMode)
            ->withChunkSize($partLimit)->withMaxLineBytes($partLimit)
            ->withMaxBytes($budget)->getIterator();
        $closedBefore=$invalidSource->closed;
        $actual=[];$actualFailure=null;
        try {
            foreach ($cursor as $key=>$part) {
                same(count($actual),$key);
                $actual[]=$part;
            }
        } catch (Throwable $failure) { $actualFailure=$failure::class; }
        same($expected,$actual);same($expectedFailure,$actualFailure);
        same($closedBefore+1,$invalidSource->closed);
        same(false,$cursor->valid());
    }
}

// Unequal limits distinguish mode selection from mere size checking.
$asymmetric=(new FileIterator($invalidSource))->withChunkSize(2)->withMaxLineBytes(5)->withMaxBytes(5);
$invalidSource->parts=["abcd\n"];
same(["abcd\n"],collectValues($asymmetric));
fails(InvalidOperationException::class,static fn()=>collectValues($asymmetric->withMode(FileReadMode::Chunks)));
$asymmetric=$asymmetric->withChunkSize(5)->withMaxLineBytes(2);
$invalidSource->parts=['abcde'];
same(['abcde'],collectValues($asymmetric->withMode(FileReadMode::Chunks)));
fails(\Componenta\Filesystem\Exception\SizeLimitExceededException::class,static fn()=>collectValues($asymmetric));

same(1,$fi->withChunkSize(1)->chunkSize);
same(1,$fi->withMaxLineBytes(1)->maxLineBytes);
same(0,$fi->withMaxBytes(0)->maxBytes);
same(null,$fi->withMaxBytes(null)->maxBytes);
same(4096,strlen($root->join(str_repeat('x',4096))->value));
same(4096,strlen($root->join(str_repeat('x',2047),str_repeat('y',2048))->value));

$source->tree=[''=>[]];
$plan=\Componenta\Filesystem\DirectoryTreePlan::build($dir,new StoragePath('empty'),1);
same(1,count($plan));same('empty',$plan[0][0]->value);same(true,$plan[0][1]);

// The plan utility must defend itself even if a third-party iterator does
// not validate direct-child relations or parent-before-child ordering.
final class RawTreeIterator implements DirectoryIteratorInterface {
    public Mode $mode { get => Mode::Recursive; }
    public Order $order { get => Order::BreadthFirst; }
    public ?int $maxDepth { get => null; }
    public ?int $limit { get => null; }
    public ?int $scanLimit { get => null; }
    public function __construct(private readonly array $entries){}
    public function withMode(Mode $mode):self{return $this;}
    public function withOrder(Order $order):self{return $this;}
    public function withMaxDepth(?int $maxDepth):self{return $this;}
    public function withLimit(?int $limit):self{return $this;}
    public function withScanLimit(?int $scanLimit):self{return $this;}
    public function files():self{return $this;}
    public function directories():self{return $this;}
    public function filter(callable $predicate):self{return $this;}
    public function matching(string $pattern):self{return $this;}
    public function prune(callable $predicate):self{return $this;}
    public function getIterator():Traversable{yield from $this->entries;}
}
final class RawTree implements DirectoryInterface {
    public string $name { get => $this->path->basename; }
    public ?DirectoryInterface $parent { get => null; }
    public function __construct(public readonly StoragePath $path,private readonly array $entries){}
    public function exists():bool{return true;}
    public function getIterator():DirectoryIteratorInterface{return new RawTreeIterator($this->entries);}
    public function file(string $name):FileInterface{throw new LogicException('Not used');}
    public function directory(string $name):DirectoryInterface{throw new LogicException('Not used');}
}
// A backend can implement the base entry contract without identifying a
// file or directory. It must not be accepted by either traversal or planning.
$unsupported=new class implements FilesystemEntryInterface {
    public StoragePath $path { get => new StoragePath('a/unknown'); }
    public string $name { get => 'unknown'; }
    public ?DirectoryInterface $parent { get => null; }
    public function exists():bool{return true;}
};
$rawSource=new class($unsupported) implements DirectoryEntrySourceInterface {
    public function __construct(private readonly FilesystemEntryInterface $entry){}
    public function entries(StoragePath $path):iterable{yield $this->entry;}
};
foreach([Order::DepthFirst,Order::BreadthFirst] as $order){
    $rawIterator=(new DirectoryIterator($rawSource,new StoragePath('a')))->withOrder($order);
    fails(InvalidOperationException::class,static fn()=>paths($rawIterator));
}
foreach([
    [$unsupported],
    [new File($source,new StoragePath('a/missing/child'))],
    [new File($source,new StoragePath('a/file')),new File($source,new StoragePath('a/file/child'))],
    [new File($source,new StoragePath('outside'))],
    [new Dir($source,new StoragePath('a'))],
    [new Dir($source,new StoragePath())],
    [new File($source,new StoragePath('a/duplicate')),new File($source,new StoragePath('a/duplicate'))],
] as $invalidEntries){
    $invalidTree=new RawTree(new StoragePath('a'),$invalidEntries);
    fails(InvalidOperationException::class,static fn()=>\Componenta\Filesystem\DirectoryTreePlan::build($invalidTree,new StoragePath('target')));
}
same(false,$directoryMetadata->createdAt===null);
$emptyDirectoryMetadata=new \Componenta\Filesystem\DirectoryMetadata();
same(null,$emptyDirectoryMetadata->createdAt);
same(null,$emptyDirectoryMetadata->modifiedAt);
same(null,$emptyDirectoryMetadata->accessedAt);
$modified=new DateTimeImmutable('2026-02-03T04:05:06.987654+03:00');
$accessed=new DateTimeImmutable('1969-12-31T23:59:59.123456-02:00');
$observed=new \Componenta\Filesystem\DirectoryMetadata(modifiedAt:$modified,accessedAt:$accessed);
same(null,$observed->createdAt);
same('2026-02-03 01:05:06.987654 UTC',$observed->modifiedAt?->format('Y-m-d H:i:s.u T'));
same('1970-01-01 01:59:59.123456 UTC',$observed->accessedAt?->format('Y-m-d H:i:s.u T'));
same('',$root->basename);same(null,$root->extension);
same('file',(new StoragePath('dir/file'))->basename);
same(null,(new StoragePath('dir/file'))->extension);
same(true,(new StoragePath('dir'))->isAncestorOf(new StoragePath('dir/file')));
same(false,(new StoragePath('dir'))->isAncestorOf(new StoragePath('dir')));
// Resource lifecycle and failure timing for an independent lazy source.
// A callback or backend failure must unwind every suspended child cursor,
// including the explicit DFS stack; no sibling may be read speculatively.
if(getenv('COMPONENTA_COVERAGE_BRANCHES')==='1')echo "BRANCH PROFILE: cursor lifecycle\n";
$lifecycleSource=new class($source) implements DirectoryEntrySourceInterface {
    public array $events=[];
    public array $tree=[''=>['a/','b'],'a'=>['a/c/','a/f'],'a/c'=>['a/c/g']];
    public ?string $failPath=null;
    public ?Throwable $failure=null;
    public function __construct(private readonly Source $handles){}
    public function entries(StoragePath $path):iterable {
        $key=$path->value;
        $this->events[]=['open',$key];
        try {
            foreach($this->tree[$key]??[] as $child){
                $this->events[]=['candidate',$child];
                yield str_ends_with($child,'/')
                    ? new Dir($this->handles,new StoragePath(substr($child,0,-1)))
                    : new File($this->handles,new StoragePath($child));
            }
            if($this->failPath===$key&&$this->failure!==null)throw $this->failure;
        }finally{$this->events[]=['close',$key];}
    }
};
$tracked=(new DirectoryIterator($lifecycleSource,$root))->withMode(Mode::Recursive);
$balance=static function()use($lifecycleSource):array {
    $opened=[];$closed=[];
    foreach($lifecycleSource->events as [$event,$key]){
        if($event==='open')$opened[]=$key;
        if($event==='close')$closed[]=$key;
    }
    sort($opened,SORT_STRING);sort($closed,SORT_STRING);
    return [$opened,$closed];
};
foreach([Order::DepthFirst,Order::BreadthFirst] as $order){
    $ordered=$tracked->withOrder($order);
    $lifecycleSource->events=[];
    $idle=$ordered->getIterator();unset($idle);same([],$lifecycleSource->events);
    $cursor=$ordered->getIterator();$cursor->rewind();same('a',$cursor->current()->path->value);
    same([['open',''],['candidate','a/']],$lifecycleSource->events);
    unset($cursor);same([[''],['']],$balance());
    $lifecycleSource->events=[];
    $filterFailure=new RuntimeException('filter failure');
    $failing=$ordered->filter(static function(FilesystemEntryInterface $entry)use($filterFailure):bool{
        if($entry->path->value==='a/c/g')throw $filterFailure;
        return true;
    });
    $actual=null;
    try{paths($failing);}catch(Throwable $e){$actual=$e;}
    same($filterFailure,$actual);same([['','a','a/c'],['','a','a/c']],$balance());
    $lifecycleSource->events=[];
    $pruneFailure=new RuntimeException('prune failure');
    $failing=$ordered->prune(static function(DirectoryInterface $entry)use($pruneFailure):bool{
        if($entry->path->value==='a/c')throw $pruneFailure;
        return false;
    });
    $actual=null;
    try{paths($failing);}catch(Throwable $e){$actual=$e;}
    same($pruneFailure,$actual);same([['','a'],['','a']],$balance());
    $lifecycleSource->events=[];
    $lifecycleSource->failPath='a/c';$lifecycleSource->failure=new RuntimeException('late source failure');
    $observed=[];$actual=null;
    $orderedCursor=$ordered->getIterator();
    try{foreach($orderedCursor as $entry)$observed[]=$entry->path->value;}catch(Throwable $e){$actual=$e;}finally{unset($orderedCursor);}
    same($lifecycleSource->failure,$actual);
    same($order===Order::DepthFirst?['a','a/c','a/c/g']:['a','b','a/c','a/f','a/c/g'],$observed);
    same([['','a','a/c'],['','a','a/c']],$balance());
    $lifecycleSource->failure=null;$lifecycleSource->failPath=null;
    // Each cursor owns its independent result and scan state. Advancing one
    // must not advance, close or consume the other.
    $lifecycleSource->events=[];
    $one=$ordered->withLimit(1)->getIterator();$two=$ordered->getIterator();
    $one->rewind();$two->rewind();same('a',$one->current()->path->value);same('a',$two->current()->path->value);
    $one->next();same(false,$one->valid());same('a',$two->current()->path->value);
    $two->next();same($order===Order::DepthFirst?'a/c':'b',$two->current()->path->value);
    unset($one,$two);
    [$opened,$closed]=$balance();same($opened,$closed);
    // Pruners may use a by-reference parameter but cannot replace the entry
    // used to choose the next subtree.
    $replaced=$ordered->prune(static function(DirectoryInterface &$entry)use($dir):bool{
        $entry=$dir->directory('other');
        return false;
    });
    same($order===Order::DepthFirst?['a','a/c','a/c/g','a/f','b']:['a','b','a/c','a/f','a/c/g'],paths($replaced));
}

if(getenv('COMPONENTA_COVERAGE_BRANCHES')==='1')echo "BRANCH PROFILE: direct traversal equivalence\n";
// Direct-child fast path: both order settings and both ways to request
// a single level retain source admission, callback order and lazy cleanup.
require __DIR__.'/Fixtures/PreviousDirectoryIterator.php';
foreach([Order::DepthFirst,Order::BreadthFirst] as $order){
    foreach([Mode::NonRecursive,Mode::Recursive] as $mode){
        $run=static function(string $class,int $scenario)use($lifecycleSource,$root,$order,$mode):array{
            $lifecycleSource->events=[];$observed=[];$keys=[];$callbacks=[];$failure=null;
            $lifecycleSource->failure=$scenario===4?new RuntimeException('source failure'):null;
            $lifecycleSource->failPath=$scenario===4?'':null;
            $iterator=(new $class($lifecycleSource,$root))->withMode($mode)->withOrder($order)
                ->withMaxDepth($mode===Mode::Recursive?1:0)
                ->prune(static function(DirectoryInterface $entry)use(&$callbacks):bool{
                    $callbacks[]=['unexpected prune',$entry->path->value];return false;
                })->filter(static function(FilesystemEntryInterface $entry)use(&$callbacks,$scenario):bool{
                    $callbacks[]=['filter',$entry->path->value];
                    if($scenario===3&&$entry->path->value==='b')throw new RuntimeException('filter failure');
                    return $scenario!==2||$entry->path->value==='b';
                });
            if($scenario===1)$iterator=$iterator->withLimit(1);
            if($scenario===2)$iterator=$iterator->withScanLimit(1);
            if($scenario===5)$iterator=$iterator->files()->directories();
            // Explicitly own and release the generator in both implementations.
            // Avoid the C-level IteratorAggregate wrapper in Xdebug path mode.
            $cursor=$iterator->getIterator();
            try{
                foreach($cursor as $key=>$entry){$keys[]=$key;$observed[]=$entry->path->value;if($scenario===6)break;}
            }catch(Throwable $e){$failure=[$e::class,$e->getMessage()];}
            finally{unset($cursor);}
            return [$observed,$keys,$callbacks,$lifecycleSource->events,$failure];
        };
        for($scenario=0;$scenario<7;++$scenario){
            same($run(\Componenta\Filesystem\PreviousDirectoryIterator::class,$scenario),$run(DirectoryIterator::class,$scenario));
        }
    }
}
$lifecycleSource->failure=null;$lifecycleSource->failPath=null;

if ($checks < 60) throw new RuntimeException('Incomplete suite');
printf("PASS core: %d checks\n", $checks);
