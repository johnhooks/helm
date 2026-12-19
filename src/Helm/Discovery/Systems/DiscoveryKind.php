<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

/** The object a pilot observed, independent of the scan that found it. */
enum DiscoveryKind: string
{
    case Planet = 'planet';
    case Belt = 'belt';
    case Deposit = 'deposit';
    case Wreck = 'wreck';
}
