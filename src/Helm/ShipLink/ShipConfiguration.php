<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\Logging\Diagnostics;
use Helm\Core\ErrorCode;
use Helm\Database\LockUnavailableException;
use Helm\Database\Transaction;
use Helm\Events\Contracts\EventDispatcher;
use Helm\Exceptions\HelmException;
use Helm\Lib\GameClock;
use Helm\ShipLink\Broadcasting\ShipStateUpdated;
use Helm\ShipLink\Components\PowerMode;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Contracts\LoadoutFactory;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Models\ShipState;
use Helm\ShipLink\System\Power;
use InvalidArgumentException;
use JsonException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use ValueError;

final readonly class ShipConfiguration
{
    public function __construct(
        private readonly GameClock $gameClock,
        private ShipStateRepository $states,
        private ActionRepository $actions,
        private LoadoutFactory $loadouts,
        private EventDispatcher $events,
        private Diagnostics $diagnostics,
        private LoggerInterface $logger,
    ) {
    }

    public function setPowerMode(int $shipId, PowerMode $mode): ShipState
    {
        try {
            [$updated, $change] = Transaction::run(function () use ($shipId, $mode): array {
                // Serialize with refits before reading the core's charge and regeneration rate.
                $this->states->lockForUpdate($shipId);
                $state = $this->states->requireOperational($shipId);
                if ($state->power_mode === $mode) {
                    return [$state, null];
                }

                $action = null;
                if ($state->current_action_id !== null) {
                    $action = $this->actions->find($state->current_action_id);
                    if ($action === null || $action->ship_post_id !== $shipId) {
                        throw new RuntimeException("Cannot verify current action {$state->current_action_id} for ship {$shipId}.");
                    }
                }

                $now = $this->gameClock->now();
                if (
                    $action !== null && !$action->status->isFinalState()
                    && $action->deferred_until !== null && $action->deferred_until <= $now
                ) {
                    throw new HelmException(
                        ErrorCode::ActionInProgress,
                        __('Wait for the pending action update before changing power mode.', 'helm')
                    );
                }

                $power = new Power($state, $this->loadouts->build($shipId), $this->gameClock);
                $charge = $power->getCurrentPower($now);
                $old = $state->power_mode;
                $state->power_mode = $mode;
                $state->power_full_at = $power->calculatePowerFullAtForLevel($charge, $now);
                if (!$this->states->update($state)) {
                    throw new RuntimeException('Failed to update power mode.');
                }
                $this->events->dispatch(new ShipStateUpdated($state));
                return [$state, [
                    'ship_id' => $shipId,
                    'action_id' => $state->current_action_id,
                    'before' => $old->value,
                    'after' => $mode->value,
                    'power_mj' => $charge,
                    'effective_at' => $now->format(DATE_ATOM),
                ]];
            });
            if ($change !== null) {
                $this->diagnostics->record('ship.power_mode_changed', $change);
            }
            return $updated;
        } catch (HelmException $error) {
            throw $error;
        } catch (LockUnavailableException $error) {
            throw new HelmException(ErrorCode::ActionInProgress, __('Ship busy. Try again.', 'helm'), $error);
        } catch (RuntimeException | InvalidArgumentException | JsonException | ValueError $error) {
            $this->logger->error('Failed to change power mode for ship {ship_id}', [
                'ship_id' => $shipId,
                'power_mode' => $mode->slug(),
                'exception' => $error,
            ]);
            throw new HelmException(
                ErrorCode::ShipUpdateFailed,
                __('Unable to update power mode. Refresh to try again.', 'helm'),
                $error
            );
        }
    }
}
