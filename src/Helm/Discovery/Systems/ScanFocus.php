<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

/** Search intent, independent of recovery actions and future PvP detection. */
enum ScanFocus: string
{
    case Survey = 'survey';
    case System = 'system';
}
