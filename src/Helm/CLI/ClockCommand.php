<?php

declare(strict_types=1);

namespace Helm\CLI;

use Helm\Exceptions\HelmException;
use Helm\Lib\GameClock;
use WP_CLI;

/** Inspect the shared Origin clock and set its local playtest speed. */
final readonly class ClockCommand
{
    public function __construct(private GameClock $clock)
    {
    }

    /**
     * Show the Origin's UTC, game time and speed.
     *
     * @when after_wp_load
     */
    public function status(): void
    {
        try {
            $sample = $this->clock->sample();
            WP_CLI::log('Server UTC: ' . $sample->real->format(DATE_RFC3339_EXTENDED));
            WP_CLI::log('Game UTC:   ' . $sample->game->format(DATE_RFC3339_EXTENDED));
            WP_CLI::log('Speed:      ' . $sample->speed . 'x');
        } catch (HelmException $error) {
            WP_CLI::error($error->getMessage());
        }
    }

    /**
     * Set the rate for all pilots, including offline pilots.
     *
     * ## OPTIONS
     *
     * <factor>
     * : Positive whole number. Use 60 for one game minute per second or 1 for normal speed.
     *
     * @when after_wp_load
     * @param string[] $args
     */
    public function speed(array $args): void
    {
        if (!in_array(wp_get_environment_type(), ['local', 'development'], true)) {
            WP_CLI::error('Game speed changes require a local or development Origin.');
            return;
        }

        $factor = filter_var($args[0] ?? '', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 3600],
        ]);
        if ($factor === false) {
            WP_CLI::error('Use a whole number from 1 to 3600 game seconds per real second.');
            return;
        }

        try {
            $this->clock->changeSpeed($factor);
        } catch (HelmException $error) {
            WP_CLI::error($error->getMessage());
            return;
        }
        $this->status();
        WP_CLI::success('Origin speed saved. Reload open Bridge tabs.');
    }
}
