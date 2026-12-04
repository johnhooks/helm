<?php

declare(strict_types=1);

namespace Helm\View;

use RuntimeException;

/**
 * Exception thrown when a view file cannot be found.
 */
final class ViewNotFoundException extends RuntimeException
{
}
