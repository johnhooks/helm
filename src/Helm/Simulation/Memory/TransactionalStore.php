<?php

declare(strict_types=1);

namespace Helm\Simulation\Memory;

use Closure;

interface TransactionalStore
{
    /** Capture a rollback operation without cloning repository dependencies. */
    public function checkpoint(): Closure;
}
