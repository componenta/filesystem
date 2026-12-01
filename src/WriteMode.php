<?php

declare(strict_types=1);

namespace Componenta\Filesystem;

enum WriteMode { case Create; case Replace; case Upsert; }
