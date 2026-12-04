<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

/** Search intent, independent of recovery actions and future PvP detection. */
enum ScanFocus: string
{
    case Survey = 'survey';
    case Resources = 'resources';
    case Salvage = 'salvage';

    public function accepts(string $kind): bool
    {
        return match ($this) {
            self::Survey => in_array($kind, ['planet', 'belt'], true),
            self::Resources => $kind === 'deposit',
            self::Salvage => $kind === 'wreck',
        };
    }
}
