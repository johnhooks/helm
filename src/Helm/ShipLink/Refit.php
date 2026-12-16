<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\Core\ErrorCode;
use Helm\Database\Transaction;
use Helm\Events\Contracts\EventDispatcher;
use Helm\Exceptions\HelmException;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Lib\Date;
use Helm\Products\Contracts\ProductRepository;
use Helm\ShipLink\Broadcasting\ShipStateUpdated;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\System\Power;
use Helm\ShipLink\System\Shields;
use Helm\Ships\ShipPost;

/** Exchange an installed component and a loose part under the action system's ship lock. */
final class Refit
{
    public function __construct(
        private readonly ShipStateRepository $states,
        private readonly InventoryRepository $inventory,
        private readonly ProductRepository $products,
        private readonly EventDispatcher $events,
    ) {
    }

    public function read(int $ship, int $owner, bool $lock = false): LoadoutSnapshot
    {
        return LoadoutSnapshot::read($ship, $owner, $this->states, $this->inventory, $this->products, $lock);
    }

    public function swap(
        int $ship,
        int $owner,
        string $revision,
        string $slot,
        int $itemId,
    ): LoadoutSnapshot {
        return Transaction::run(function () use ($ship, $owner, $revision, $slot, $itemId) {
            if ($this->states->lockForUpdate($ship) !== null) {
                throw new HelmException(ErrorCode::LoadoutBusy, __('Ship busy. Wait until the current action finishes.', 'helm'));
            }
            if (ShipPost::fromId($ship)?->ownerId() !== $owner) {
                throw new HelmException(ErrorCode::LoadoutConflict, __('Ship ownership changed.', 'helm'));
            }
            $before = $this->read($ship, $owner, true);
            if ($before->toArray()['revision'] !== $revision) {
                throw new HelmException(ErrorCode::LoadoutConflict, __('Ship or inventory changed. Refresh before swapping.', 'helm'));
            }
            $old = $before->fitted[$slot] ?? null;
            $spare = $before->spares[$itemId] ?? null;
            if (
                $old === null || !$old->slot()->isRequired()
                || $spare === null || $spare->product()->type !== $slot || $spare->condition() <= 0
            ) {
                throw new HelmException(ErrorCode::LoadoutConflict, __('Choose an available, compatible replacement.', 'helm'));
            }

            // Both parts stay aboard, so used cargo and capacity change by the same amount.
            if ($before->cargoUsed > (new Loadout($before->fitted))->cargoCapacity() + 1e-8) {
                throw new HelmException(ErrorCode::LoadoutConflict, __('Not enough cargo space for this fit.', 'helm'));
            }

            if (!$this->inventory->transfer($old->component(), $owner, LocationType::Ship, $ship)) {
                throw new HelmException(ErrorCode::LoadoutUnavailable, __('Unable to return the fitted component to cargo.', 'helm'));
            }
            if (!$this->inventory->transfer($spare->component(), $owner, LocationType::Ship, $ship, $slot)) {
                throw new HelmException(ErrorCode::LoadoutUnavailable, __('Unable to install the replacement.', 'helm'));
            }

            $after = $this->read($ship, $owner, true);
            if ($after->fitted[$slot]->id() !== $itemId || !isset($after->spares[$old->id()])) {
                throw new HelmException(ErrorCode::LoadoutUnavailable, __('Unable to verify the swap. Refresh to check the fitted component.', 'helm'));
            }
            $this->preserveCharge($slot, $before, $after);
            if (!$this->states->update($after->state)) {
                throw new HelmException(ErrorCode::LoadoutUnavailable, __('Unable to save the new loadout.', 'helm'));
            }
            $this->events->dispatch(new ShipStateUpdated($after->state, true));
            return $after;
        });
    }

    private function preserveCharge(string $slot, LoadoutSnapshot $before, LoadoutSnapshot $after): void
    {
        $now = Date::now();
        $state = $after->state;
        $original = new Loadout($before->fitted);
        $replacement = new Loadout($after->fitted);
        if ($slot === 'core') {
            $level = (new Power($before->state, $original))->getCurrentPower($now);
            $power = new Power($state, $replacement);
            if ($power->getRegenRate() <= 0) {
                throw new HelmException(ErrorCode::LoadoutUnavailable, __('Unable to verify the replacement core’s recharge rate.', 'helm'));
            }
            $state->power_full_at = $power->calculatePowerFullAtForLevel($level, $now);
        } elseif ($slot === 'shield') {
            $level = (new Shields($before->state, $original))->getCurrentStrength($now);
            $state->shields_max = (float) $replacement->shield()->product()->capacity;
            $shields = new Shields($state, $replacement);
            if ($state->shields_max <= 0 || $shields->getRegenRate() <= 0) {
                throw new HelmException(ErrorCode::LoadoutUnavailable, __('Unable to verify the replacement shield’s capacity or recovery rate.', 'helm'));
            }
            $state->shields_full_at = $shields->calculateFullAtForLevel($level, $now);
        }
    }
}
