<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use RuntimeException;

/**
 * The checkpoint was cancelled or taken over while the worker waited.
 */
final class ClaimLostException extends RuntimeException
{
}
