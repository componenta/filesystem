<?php

declare(strict_types=1);

use Componenta\Filesystem\{ConditionalStreamWritableFileInterface, DeletableFileInterface, DirectoryInterface, FileIteratorInterface, FileMetadata, FileTransfer, StoragePath, WriteMode};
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
FileTransfer::copy($source,$target,17); same([[$source->stream,WriteMode::Create,17]],$target->writes); same(1,$source->opens); same(1,$source->stream->closes); same(0,$source->deletes);
foreach ([WriteMode::Replace,WriteMode::Upsert] as $mode) { $s=new ProbeFile();$d=new ProbeFile();FileTransfer::copy($s,$d,mode:$mode);same([[$s->stream,$mode,null]],$d->writes);same(1,$s->stream->closes); }
$s=new ProbeFile();$d=new ProbeFile();FileTransfer::move($s,$d);same([[$s->stream,WriteMode::Create,null]],$d->writes);same(1,$s->deletes);same(1,$s->stream->closes);
$s=new ProbeFile();$d=new ProbeFile();$s->openFailure=new RuntimeException('open');same($s->openFailure,fails(RuntimeException::class,static fn()=>FileTransfer::move($s,$d)));same([],$d->writes);same(0,$s->deletes);same(0,$s->stream->closes);
$s=new ProbeFile();$d=new ProbeFile();$d->writeFailure=new RuntimeException('write');same($d->writeFailure,fails(RuntimeException::class,static fn()=>FileTransfer::move($s,$d)));same(1,$s->stream->closes);same(0,$s->deletes);
$s=new ProbeFile();$d=new ProbeFile();$s->stream->closeFailure=new RuntimeException('close');$e=fails(TransferStreamCleanupException::class,static fn()=>FileTransfer::move($s,$d));same(true,$e->destinationWritten);same(null,$e->operationFailure);same($s->stream->closeFailure,$e->cleanupFailure);same(0,$s->deletes);
$s=new ProbeFile();$d=new ProbeFile();$s->stream->closeFailure=new RuntimeException('close');$d->writeFailure=new RuntimeException('write');$e=fails(TransferStreamCleanupException::class,static fn()=>FileTransfer::move($s,$d));same(null,$e->destinationWritten);same($d->writeFailure,$e->operationFailure);same($s->stream->closeFailure,$e->cleanupFailure);same(0,$s->deletes);
$s=new ProbeFile();$d=new ProbeFile();$s->deleteFailure=new RuntimeException('delete');$e=fails(TransferSourceDeletionException::class,static fn()=>FileTransfer::move($s,$d));same($s->deleteFailure,$e->getPrevious());same(1,$s->deletes);same([[$s->stream,WriteMode::Create,null]],$d->writes);
printf("PASS transfer orchestration: %d checks\n",$checks);
