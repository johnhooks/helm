<?php

declare(strict_types=1);

namespace Helm\Database;

use RuntimeException;

/** Transient contention; the operation may be retried without changing its intent. */
final class LockUnavailableException extends RuntimeException
{
    /** MySQL and MariaDB timeout, deadlock and NOWAIT errors. */
    public static function isContention(int $errno): bool
    {
        return in_array($errno, [1205, 1213, 3572], true);
    }
}
