<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

enum TemporaryResourceState
{
    case Active;
    case Cleaning;
    case Closed;
    case Released;
    case CleanupFailed;
}
