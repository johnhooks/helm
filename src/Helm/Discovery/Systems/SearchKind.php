<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

/** Independent searches advanced by a single system scan. */
enum SearchKind: string
{
    case Resources = 'resources';
    case Salvage = 'salvage';
}
