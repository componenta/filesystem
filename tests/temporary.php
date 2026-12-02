<?php

declare(strict_types=1);

namespace Componenta\Filesystem {
    // Deterministic collision injection in this isolated test process only.
    function random_bytes(int $length): string
    {
        if ($GLOBALS['temporaryRandom'] !== []) return array_shift($GLOBALS['temporaryRandom']);
        return \random_bytes($length);
    }
}

namespace {
    use Componenta\Filesystem\{ConditionalWritableFileInterface, DirectoryIteratorInterface, ExclusiveCreatableDirectoryInterface, DeletableFileInterface, FileIteratorInterface, RecursiveDeletableDirectoryInterface, StoragePath, TemporaryResource, TemporaryResourceState as State, WritableDirectoryInterface, WritableFileInterface, WriteMode};
    use Componenta\Filesystem\Exception\{EntryAlreadyExistsException, InvalidOperationException, TemporaryAllocationException, WriteException};
    use Psr\Http\Message\StreamInterface;

    require getenv('COMPONENTA_TEST_AUTOLOAD') ?: dirname(__DIR__).'/vendor/autoload.php';
    $temporaryRandom = [];
    $checks = 0;
    function same(mixed $expected, mixed $actual): void {
        ++$GLOBALS['checks']; if ($expected !== $actual) throw new RuntimeException('Unexpected result: '.var_export([$expected,$actual],true));
    }
    function fails(string $type, callable $call): Throwable {
        ++$GLOBALS['checks']; try { $call(); } catch (Throwable $e) { if ($e instanceof $type) return $e; throw $e; }
        throw new RuntimeException('Expected '.$type);
    }
    final class TempProbeStore {
        public array $entries = [];
        public int $creates = 0;
        public int $deletes = 0;
        public ?Throwable $allocationFailure = null;
        public ?Throwable $cleanupFailure = null;
        public ?Closure $duringCleanup = null;
        public function create(StoragePath $path, ?string $content): void {
            ++$this->creates;
            if (array_key_exists($path->value, $this->entries)) throw new EntryAlreadyExistsException('Occupied');
            $this->entries[$path->value] = $content;
            if ($this->allocationFailure !== null) throw $this->allocationFailure;
        }
        public function delete(StoragePath $path): void {
            ++$this->deletes;
            if ($this->duringCleanup !== null) ($this->duringCleanup)();
            unset($this->entries[$path->value]);
            if ($this->cleanupFailure !== null) throw $this->cleanupFailure;
        }
    }
    class TempPlainFile implements WritableFileInterface {
        public string $name { get => $this->path->basename; }
        public ?string $extension { get => null; }
        public ?WritableDirectoryInterface $parent { get => null; }
        public function __construct(protected readonly TempProbeStore $store, public readonly StoragePath $path) {}
        public function exists(): bool { return isset($this->store->entries[$this->path->value]); }
        public function getIterator(): FileIteratorInterface { throw new LogicException('Not used'); }
        public function read(?int $maxBytes = null): string { return $this->store->entries[$this->path->value]; }
        public function readStream(): StreamInterface { throw new LogicException('Not used'); }
        public function write(string $content): void { throw new LogicException('Must use Create mode'); }
        public function writeStream(StreamInterface $stream, ?int $maxBytes = null): void { throw new LogicException('Not used'); }
    }
    final class TempConditionalOnlyFile extends TempPlainFile implements ConditionalWritableFileInterface {
        public function writeWithMode(string $content,WriteMode $mode):void {throw new LogicException('Must reject before creation');}
    }
    final class TempDeleteOnlyFile extends TempPlainFile implements DeletableFileInterface {
        public function delete():void {throw new LogicException('Must reject before deletion');}
    }
    final class TempProbeFile extends TempPlainFile implements ConditionalWritableFileInterface, DeletableFileInterface {
        public function writeWithMode(string $content, WriteMode $mode): void {
            if ($mode !== WriteMode::Create) throw new LogicException('Expected Create');
            $this->store->create($this->path,$content);
        }
        public function delete(): void { $this->store->delete($this->path); }
    }
    class TempPlainDirectory implements WritableDirectoryInterface {
        public string $name { get => $this->path->basename; }
        public ?WritableDirectoryInterface $parent { get => null; }
        public ?WritableFileInterface $fileOverride = null;
        public ?WritableDirectoryInterface $directoryOverride = null;
        public function __construct(protected readonly TempProbeStore $store, public readonly StoragePath $path) {}
        public function exists(): bool { return array_key_exists($this->path->value,$this->store->entries); }
        public function getIterator(): DirectoryIteratorInterface { throw new LogicException('Not used'); }
        public function file(string $name): WritableFileInterface { return $this->fileOverride ?? new TempProbeFile($this->store,$this->path->join($name)); }
        public function directory(string $name): WritableDirectoryInterface { return $this->directoryOverride ?? new TempProbeDirectory($this->store,$this->path->join($name)); }
    }
    final class TempExclusiveOnlyDirectory extends TempPlainDirectory implements ExclusiveCreatableDirectoryInterface {
        public function create(bool $recursive=false):void{throw new LogicException('Must reject before creation');}
        public function createExclusive():void{throw new LogicException('Must reject before creation');}
    }
    final class TempRecursiveOnlyDirectory extends TempPlainDirectory implements RecursiveDeletableDirectoryInterface {
        public function delete():void{throw new LogicException('Must reject before deletion');}
        public function deleteRecursively():void{throw new LogicException('Must reject before deletion');}
    }
    final class TempProbeDirectory extends TempPlainDirectory implements ExclusiveCreatableDirectoryInterface, RecursiveDeletableDirectoryInterface {
        public function create(bool $recursive = false): void { throw new LogicException('Must exclusively create'); }
        public function createExclusive(): void { $this->store->create($this->path,null); }
        public function delete(): void { throw new LogicException('Must delete recursively'); }
        public function deleteRecursively(): void { $this->store->delete($this->path); }
    }
    $store = new TempProbeStore();
    $parent = new TempProbeDirectory($store,new StoragePath('work'));
    $collision = str_repeat('a',16); $next = str_repeat('b',16);
    $firstPath = 'work/tmp-'.bin2hex($collision); $nextPath = 'work/tmp-'.bin2hex($next);
    $store->entries[$firstPath] = 'keep'; $temporaryRandom = [$collision,$next];
    $lease = TemporaryResource::createFile($parent);
    same($nextPath,$lease->entry->path->value); same('',$lease->entry->read()); same(State::Active,$lease->state);
    same('keep',$store->entries[$firstPath]); same(2,$store->creates); same(0,$store->deletes);
    fails(Error::class,static fn()=>clone $lease); fails(InvalidOperationException::class,static fn()=>serialize($lease));
    $lease->close(); same(State::Closed,$lease->state); same(false,$lease->entry->exists()); same(1,$store->deletes);
    // Never delete a replacement after an earlier successful close.
    $store->entries[$nextPath] = 'replacement'; $lease->close(); same('replacement',$store->entries[$nextPath]); same(1,$store->deletes);
    $temporaryRandom = array_fill(0,8,$collision); $before=$store->creates;
    fails(WriteException::class,static fn()=>TemporaryResource::createDirectory($parent)); same(8,$store->creates-$before); same('keep',$store->entries[$firstPath]);
    $lease = TemporaryResource::createDirectory($parent); same(State::Active,$lease->state); same(true,$lease->entry->exists());
    $lease->release(); $lease->release(); $lease->close(); same(State::Released,$lease->state); same(true,$lease->entry->exists());
    $path=$lease->entry->path->value; unset($lease); gc_collect_cycles(); same(true,array_key_exists($path,$store->entries));
    $lease=TemporaryResource::createDirectory($parent); $path=$lease->entry->path->value; unset($lease); gc_collect_cycles(); same(true,array_key_exists($path,$store->entries));
    $store->allocationFailure=new RuntimeException('published then failed'); $before=$store->deletes;
    $error=fails(TemporaryAllocationException::class,static fn()=>TemporaryResource::createFile($parent));
    same($store->allocationFailure,$error->getPrevious()); same(true,array_key_exists($error->path->value,$store->entries)); same($before,$store->deletes); $store->allocationFailure=null;
    $lease=TemporaryResource::createFile($parent); $store->cleanupFailure=new RuntimeException('deleted then failed');
    same($store->cleanupFailure,fails(RuntimeException::class,static fn()=>$lease->close())); same(State::CleanupFailed,$lease->state);
    $store->entries[$lease->entry->path->value]='replacement'; $before=$store->deletes;
    fails(InvalidOperationException::class,static fn()=>$lease->close()); fails(InvalidOperationException::class,static fn()=>$lease->release());
    same($before,$store->deletes); same('replacement',$lease->entry->read()); $store->cleanupFailure=null;
    $lease=TemporaryResource::createDirectory($parent);
    $store->duringCleanup=static function()use($lease):void { same(State::Cleaning,$lease->state); fails(InvalidOperationException::class,static fn()=>$lease->close()); fails(InvalidOperationException::class,static fn()=>$lease->release()); };
    $lease->close(); same(State::Closed,$lease->state); same(false,$lease->entry->exists()); $store->duringCleanup=null;
    // Optional capabilities are mandatory for ownership: reject before invoking
    // any creation or deletion, even if a backend resolves a writable handle.
    $beforeCreates = $store->creates; $beforeDeletes = $store->deletes;
    $beforeEntries = $store->entries;
    $parent->fileOverride = new TempPlainFile($store,new StoragePath('work/unconditional'));
    fails(InvalidOperationException::class,static fn()=>TemporaryResource::createFile($parent));
    $parent->directoryOverride = new TempPlainDirectory($store,new StoragePath('work/non-exclusive'));
    fails(InvalidOperationException::class,static fn()=>TemporaryResource::createDirectory($parent));
    // Each required capability is tested independently, with a matching
    // resolved address so the later path-binding guard cannot mask a failure.
    $candidate=new StoragePath($nextPath);
    foreach([new TempConditionalOnlyFile($store,$candidate),new TempDeleteOnlyFile($store,$candidate)] as $incomplete){
        $temporaryRandom=[$next];$parent->fileOverride=$incomplete;
        fails(InvalidOperationException::class,static fn()=>TemporaryResource::createFile($parent));
    }
    foreach([new TempExclusiveOnlyDirectory($store,$candidate),new TempRecursiveOnlyDirectory($store,$candidate)] as $incomplete){
        $temporaryRandom=[$next];$parent->directoryOverride=$incomplete;
        fails(InvalidOperationException::class,static fn()=>TemporaryResource::createDirectory($parent));
    }
    // A capable but misbound handle must not create or delete an unrelated address.
    $parent->fileOverride = new TempProbeFile($store,new StoragePath('elsewhere/file'));
    $parent->directoryOverride = new TempProbeDirectory($store,new StoragePath('elsewhere/directory'));
    fails(InvalidOperationException::class,static fn()=>TemporaryResource::createFile($parent));
    fails(InvalidOperationException::class,static fn()=>TemporaryResource::createDirectory($parent));
    same($beforeCreates,$store->creates); same($beforeDeletes,$store->deletes);
    same($beforeEntries,$store->entries);
    $class = TemporaryResource::class;
    fails(InvalidOperationException::class,static fn()=>unserialize('O:'.strlen($class).':"'.$class.'":0:{}'));
    same($beforeEntries,$store->entries);
    printf("PASS temporary resource lifecycle: %d checks\n",$checks);
}
