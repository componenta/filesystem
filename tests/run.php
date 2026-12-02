<?php

declare(strict_types=1);

use Componenta\Filesystem\{DirectoryEntrySourceInterface, DirectoryInterface, DirectoryIterator, DirectoryTraversalMode as Mode, DirectoryTraversalOrder as Order, FileInterface, FileIterator, FileReadMode, FileReadSourceInterface, FilesystemEntryInterface, StoragePath};
use Componenta\Filesystem\Exception\{InvalidOperationException, InvalidPathException, TraversalLimitExceededException};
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
    try { $call(); } catch (Throwable $e) { if ($e instanceof $type) return; throw $e; }
    throw new RuntimeException('Expected '.$type);
}
function paths(iterable $entries): array {
    return array_map(static fn(FilesystemEntryInterface $e) => $e->path->value, iterator_to_array($entries, false));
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
same(4096, strlen((new StoragePath(str_repeat('x',4094)))->join('y')->value));
fails(InvalidPathException::class, static fn() => (new StoragePath(str_repeat('x',4095)))->join('y'));
$class = StoragePath::class;
fails(InvalidPathException::class, static fn() => unserialize('O:'.strlen($class).':"'.$class.'":1:{s:5:"value";s:4:"../x";}'));
$source = new Source(); $dir = new Dir($source, $root); $it = $dir->getIterator(); $pending = $it->getIterator(); same(0, $source->calls); unset($pending);
same(['a','b'], paths($dir));
$recursive = $it->withMode(Mode::Recursive);
same(['a','a/c','b'], paths($recursive)); same(['a','b','a/c'], paths($recursive->withOrder(Order::BreadthFirst))); same(['a','b'], paths($recursive->withMaxDepth(1))); same([], paths($recursive->withMaxDepth(0))); same(['a','b'], paths($recursive->withMaxDepth(0)->withMode(Mode::NonRecursive))); same(Mode::NonRecursive, $it->mode);
same(['a/c','b'], paths($recursive->files())); same(['a'], paths($recursive->directories())); same([], paths($recursive->files()->directories())); same(['a/c'], paths($recursive->files()->matching('c'))); same(['b'], paths($recursive->files()->prune(static fn(DirectoryInterface $d): bool => $d->name === 'a')));
same(['a/c','b'], paths($recursive->files()->filter(static function (FileInterface &$f) use ($dir): bool { $f = $dir->file('other'); return true; })));
same([], paths($recursive->withLimit(0))); same(['a/c'], paths($recursive->files()->withLimit(1)->withScanLimit(2))); fails(TraversalLimitExceededException::class, static fn() => paths($recursive->files()->withLimit(1)->withScanLimit(1))); fails(TraversalLimitExceededException::class, static fn() => paths($recursive->withScanLimit(2))); same(paths($recursive), paths($recursive->withScanLimit(3)));
fails(InvalidArgumentException::class, static fn() => $recursive->matching('a/*')); fails(InvalidArgumentException::class, static fn() => $recursive->withMaxDepth(-1));
$source->tree[''] = ['a/b']; fails(InvalidOperationException::class, static fn() => paths($it));
$file = $dir->file('b'); $fi = $file->getIterator(); $before = $source->calls; $pending = $fi->getIterator(); same($before, $source->calls);
same([0=>"a\n",1=>'b'], iterator_to_array($pending)); same(["a\n",'b'], iterator_to_array($file,false)); same(['ab'], iterator_to_array($fi->withMode(FileReadMode::Chunks),false)); same(FileReadMode::Lines,$fi->mode); same(65536,$fi->chunkSize); same(2,$fi->withChunkSize(2)->chunkSize); fails(InvalidArgumentException::class,static fn()=>$fi->withChunkSize(0)); fails(InvalidArgumentException::class,static fn()=>$fi->withMaxBytes(-1)); fails(InvalidArgumentException::class,static fn()=>$fi->withMaxLineBytes(0));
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
same('2026-01-01 22:04:05.123456 UTC',$directoryMetadata->createdAt->format('Y-m-d H:i:s.u T'));
same(null,$directoryMetadata->modifiedAt);same(null,$directoryMetadata->accessedAt);
// A serialized path is untrusted input even when its declared property is typed.
foreach (['O:'.strlen($class).':"'.$class.'":0:{}','O:'.strlen($class).':"'.$class.'":1:{s:5:"value";i:1;}'] as $invalid) {
    fails(InvalidPathException::class,static fn()=>unserialize($invalid));
}
same('one/файл.txt',(string)$p);
same(null,(new StoragePath('.env'))->extension);
same(null,(new StoragePath('file.'))->extension);
same('gz',(new StoragePath('file.tar.gz'))->extension);
same($p,$p->join());
same(false,(new StoragePath('one'))->isAncestorOf(new StoragePath('one-two')));
if ($checks < 60) throw new RuntimeException('Incomplete suite');
printf("PASS core: %d checks\n", $checks);
