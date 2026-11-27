<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\ScanRoute;

/** Stable public reasons for ending a scan. */
enum StopReason: string
{
    case PlayerStopped = 'player_stopped';
    case Resources = 'resource_exhausted';
    case Revisited = 'revisited_node';

    public function message(): string
    {
        return match ($this) {
            self::PlayerStopped => __('Scan stopped by the player.', 'helm'),
            self::Resources => __('Scanning stopped because there is insufficient power for another cycle.', 'helm'),
            self::Revisited => __('Scanning stopped because the route returned to a previously discovered node.', 'helm'),
        };
    }
}
