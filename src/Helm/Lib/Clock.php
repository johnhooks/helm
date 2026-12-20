<?php

declare(strict_types=1);

namespace Helm\Lib;

use DateTimeImmutable;

/** Real UTC, including the fixed UTC source used by detached simulations. */
class Clock
{
    public function now(): DateTimeImmutable
    {
        return Date::now();
    }
}
