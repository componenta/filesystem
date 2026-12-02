<?php

declare(strict_types=1);

namespace Componenta\Filesystem\Exception;

/** The destination write succeeded, but source deletion did not return successfully. */
final class TransferSourceDeletionException extends \RuntimeException implements FilesystemExceptionInterface {}
