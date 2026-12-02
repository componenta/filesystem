<?php

declare(strict_types=1);

use Componenta\Filesystem\{ConditionalStreamWritableFileInterface, DeletableFileInterface, DirectoryInterface, DirectoryIteratorInterface, DirectoryTransfer, FileInterface, FileIteratorInterface, FileMetadata, FileTransfer, RecursiveDeletableDirectoryInterface, StoragePath, TreeImportableDirectoryInterface, WriteMode};
use Componenta\Filesystem\Exception\{InvalidOperationException, TransferSourceDeletionException, TransferStreamCleanupException};
use Psr\Http\Message\StreamInterface;

require getenv('COMPONENTA_TEST_AUTOLOAD') ?: dirname(__DIR__).'/vendor/autoload.php';
$checks = 0;
function same(mixed $expected, mixed $actual): void {
    ++$GLOBALS['checks']; if ($expected !== $actual) throw new RuntimeException('Unexpected result: '.var_export([$expected,$actual],true));
}
function fails(string $type, callable $call): Throwable {
    ++$GLOBALS['checks']; try { $call(); } catch (Throwable $e) { if ($e instanceof $type) return $e; throw $e; }
    throw new RuntimeException('Expected '.$type);
}
final class ProbeStream implements StreamInterface {
    public int $closes = 0;
    public ?Throwable $closeFailure = null;
    public function __toString(): string { throw new LogicException('Must not stringify input.'); }
    public function close(): void { ++$this->closes; if ($this->closeFailure !== null) throw $this->closeFailure; }
    public function detach() { throw new LogicException('Not used'); }
    public function getSize(): ?int { throw new LogicException('Must not require size.'); }
    public function tell(): int { throw new LogicException('Not used'); }
    public function eof(): bool { throw new LogicException('Not used'); }
    public function isSeekable(): bool { return false; }
    public function seek(int $offset, int $whence = SEEK_SET): void { throw new LogicException('Must not seek.'); }
    public function rewind(): void { throw new LogicException('Must not rewind.'); }
    public function isWritable(): bool { return false; }
    public function write(string $string): int { throw new LogicException('Not used'); }
    public function isReadable(): bool { return $this->closes === 0; }
    public function read(int $length): string { throw new LogicException('Only the destination consumes the input.'); }
    public function getContents(): string { throw new LogicException('Must not buffer.'); }
    public function getMetadata(?string $key = null) { return $key === null ? [] : null; }
}
final class ProbeFile implements DeletableFileInterface, ConditionalStreamWritableFileInterface {
    public StoragePath $path { get => new StoragePath('same-logical-path'); }
    public string $name { get => $this->path->basename; }
    public ?string $extension { get => null; }
    public ?DirectoryInterface $parent { get => null; }
    public int $opens = 0;
    public int $deletes = 0;
    public ?Throwable $openFailure = null;
    public ?Throwable $writeFailure = null;
    public ?Throwable $deleteFailure = null;
    public array $writes = [];
    public function __construct(public readonly ProbeStream $stream = new ProbeStream()) {}
    public function exists(): bool { throw new LogicException('No check-then-write.'); }
    public function getIterator(): FileIteratorInterface { throw new LogicException('Not used'); }
    public function read(?int $maxBytes = null): string { throw new LogicException('Must stream.'); }
    public function readStream(): StreamInterface { ++$this->opens; if ($this->openFailure !== null) throw $this->openFailure; return $this->stream; }
    public function write(string $content): void { throw new LogicException('Must stream.'); }
    public function writeStream(StreamInterface $stream, ?int $maxBytes = null): void { throw new LogicException('Must enforce condition.'); }
    public function writeStreamWithMode(StreamInterface $stream, WriteMode $mode, ?int $maxBytes = null): void {
        if (!$stream->isReadable()) throw new LogicException('Source stream closed too early.');
        $this->writes[] = [$stream,$mode,$maxBytes];
        if ($this->writeFailure !== null) throw $this->writeFailure;
    }
    public function delete(): void {
        ++$this->deletes; if ($this->stream->closes !== 1) throw new LogicException('Source deleted before stream cleanup.');
        if ($this->deleteFailure !== null) throw $this->deleteFailure;
    }
}
$empty = new FileMetadata(0); same(0,$empty->size); same(null,$empty->createdAt); same(null,$empty->modifiedAt); same(null,$empty->accessedAt);
fails(InvalidArgumentException::class,static fn()=>new FileMetadata(-1));
$time = new DateTimeImmutable('2026-01-02T03:04:05.123456+05:00');
$metadata = new FileMetadata(9,$time,$time,$time);
foreach ([$metadata->createdAt,$metadata->modifiedAt,$metadata->accessedAt] as $at) { same('UTC',$at->getTimezone()->getName()); same($time->format('U.u'),$at->format('U.u')); }
$source = new ProbeFile(); $target = new ProbeFile();
fails(InvalidArgumentException::class,static fn()=>FileTransfer::copy($source,$target,-1));
fails(InvalidOperationException::class,static fn()=>FileTransfer::move($source,$source)); same(0,$source->opens); same(0,$source->deletes);
$zeroSource=new ProbeFile();$zeroTarget=new ProbeFile();
FileTransfer::copy($zeroSource,$zeroTarget,0);
same([[$zeroSource->stream,WriteMode::Create,0]],$zeroTarget->writes);
same(1,$zeroSource->stream->closes);
FileTransfer::copy($source,$target,17); same([[$source->stream,WriteMode::Create,17]],$target->writes); same(1,$source->opens); same(1,$source->stream->closes); same(0,$source->deletes);
foreach ([WriteMode::Replace,WriteMode::Upsert] as $mode) { $s=new ProbeFile();$d=new ProbeFile();FileTransfer::copy($s,$d,mode:$mode);same([[$s->stream,$mode,null]],$d->writes);same(1,$s->stream->closes); }
$s=new ProbeFile();$d=new ProbeFile();FileTransfer::move($s,$d);same([[$s->stream,WriteMode::Create,null]],$d->writes);same(1,$s->deletes);same(1,$s->stream->closes);
$s=new ProbeFile();$d=new ProbeFile();$s->openFailure=new RuntimeException('open');same($s->openFailure,fails(RuntimeException::class,static fn()=>FileTransfer::move($s,$d)));same([],$d->writes);same(0,$s->deletes);same(0,$s->stream->closes);
$s=new ProbeFile();$d=new ProbeFile();$d->writeFailure=new RuntimeException('write');same($d->writeFailure,fails(RuntimeException::class,static fn()=>FileTransfer::move($s,$d)));same(1,$s->stream->closes);same(0,$s->deletes);
$s=new ProbeFile();$d=new ProbeFile();$s->stream->closeFailure=new RuntimeException('close');$e=fails(TransferStreamCleanupException::class,static fn()=>FileTransfer::move($s,$d));same(true,$e->destinationWritten);same(null,$e->operationFailure);same($s->stream->closeFailure,$e->cleanupFailure);same(0,$s->deletes);
$s=new ProbeFile();$d=new ProbeFile();$s->stream->closeFailure=new RuntimeException('close');$d->writeFailure=new RuntimeException('write');$e=fails(TransferStreamCleanupException::class,static fn()=>FileTransfer::move($s,$d));same(null,$e->destinationWritten);same($d->writeFailure,$e->operationFailure);same($s->stream->closeFailure,$e->cleanupFailure);same(0,$s->deletes);
$s=new ProbeFile();$d=new ProbeFile();$s->deleteFailure=new RuntimeException('delete');$e=fails(TransferSourceDeletionException::class,static fn()=>FileTransfer::move($s,$d));same($s->deleteFailure,$e->getPrevious());same(1,$s->deletes);same([[$s->stream,WriteMode::Create,null]],$d->writes);
// Independent orchestration probe: no adapter can accidentally make a bad
// ordering appear correct by implementing deletion itself inside import.
final class DirectoryProbe implements TreeImportableDirectoryInterface, RecursiveDeletableDirectoryInterface {
    public string $name { get => $this->path->basename; }
    public ?DirectoryInterface $parent { get => null; }
    public array $imports = [];
    public int $deletes = 0;
    public ?Throwable $importFailure = null;
    public ?Throwable $deleteFailure = null;
    public bool $imported = false;
    public ?self $expectedDestination = null;
    public function __construct(public readonly StoragePath $path) {}
    public function exists(): bool { throw new LogicException('No precheck'); }
    public function getIterator(): DirectoryIteratorInterface { throw new LogicException('Destination owns enumeration'); }
    public function file(string $name): FileInterface { throw new LogicException('Not used'); }
    public function directory(string $name): DirectoryInterface { throw new LogicException('Not used'); }
    public function delete(): void { throw new LogicException('Must delete recursively'); }
    public function deleteRecursively(): void {
        ++$this->deletes;
        if ($this->expectedDestination !== null && !$this->expectedDestination->imported) {
            throw new LogicException('Source deleted before successful import.');
        }
        if ($this->deleteFailure !== null) throw $this->deleteFailure;
    }
    public function importFrom(DirectoryInterface $source, ?int $maxEntries = null, ?int $maxBytes = null): void {
        $this->imports[] = [$source, $maxEntries, $maxBytes];
        if ($this->importFailure !== null) throw $this->importFailure;
        $this->imported = true;
    }
}
$src=new DirectoryProbe(new StoragePath('src'));
$dst=new DirectoryProbe(new StoragePath('dst'));
$root=new DirectoryProbe(new StoragePath());
$src->expectedDestination=$dst;
fails(InvalidArgumentException::class,static fn()=>DirectoryTransfer::copy($src,$dst,0));
fails(InvalidArgumentException::class,static fn()=>DirectoryTransfer::copy($src,$dst,null,-1));
fails(InvalidOperationException::class,static fn()=>DirectoryTransfer::copy($src,$src));
fails(InvalidOperationException::class,static fn()=>DirectoryTransfer::copy($src,$root));
fails(InvalidOperationException::class,static fn()=>DirectoryTransfer::move($root,$dst));
same([],$dst->imports);same([],$src->imports);same([],$root->imports);same(0,$root->deletes);
DirectoryTransfer::copy($root,$dst,4,0);
same([[$root,4,0]],$dst->imports);same(0,$root->deletes);
DirectoryTransfer::move($src,$dst,17,100);
same([[$root,4,0],[$src,17,100]],$dst->imports);same(1,$src->deletes);
$src=new DirectoryProbe(new StoragePath('src'));$dst=new DirectoryProbe(new StoragePath('dst'));
$src->expectedDestination=$dst;
$dst->importFailure=new RuntimeException('failed import, possibly after publication');
same($dst->importFailure,fails(RuntimeException::class,static fn()=>DirectoryTransfer::move($src,$dst)));
same(0,$src->deletes);
$dst->importFailure=null;$src->deleteFailure=new RuntimeException('partial deletion');
$error=fails(TransferSourceDeletionException::class,static fn()=>DirectoryTransfer::move($src,$dst));
same($src->deleteFailure,$error->getPrevious());same(true,$dst->imported);same(1,$src->deletes);
// Read-cleanup exceptions preserve the primary failure, even when cleanup
// failed after an otherwise successful read.
$readFailure=new \Componenta\Filesystem\Exception\ReadException('read failed');
$closeFailure=new RuntimeException('close failed');
$cleanup=new \Componenta\Filesystem\Exception\ReadCleanupException($closeFailure,$readFailure);
same(true,$cleanup instanceof \Componenta\Filesystem\Exception\FilesystemExceptionInterface);
same($readFailure,$cleanup->readFailure);same($closeFailure,$cleanup->getPrevious());
$cleanup=new \Componenta\Filesystem\Exception\ReadCleanupException($closeFailure);
same(null,$cleanup->readFailure);same($closeFailure,$cleanup->getPrevious());
printf("PASS transfer orchestration: %d checks\n",$checks);
