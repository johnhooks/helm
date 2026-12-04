<?php

declare(strict_types=1);

namespace Helm\Database;

use RuntimeException;

/** Transient contention; the operation may be retried without changing its intent. */
final class LockUnavailableException extends RuntimeException
{
}
