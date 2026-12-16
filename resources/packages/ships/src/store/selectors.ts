import { createRegistrySelector, createSelector } from '@wordpress/data';
import type { HelmError } from '@helm/errors';
import { store as productsStore } from '@helm/products';
import type {
	ShipLoadout,
	ShipState,
	SystemComponentResponse,
	SystemStats,
	WithRestLinks,
} from '@helm/types';
import type { State } from './types';
import { systemStats } from '../system-stats';
import { expectLoadout, getSystemSlots } from './utils';

export const getShip = (
	state: State,
	_shipId: number
): WithRestLinks<ShipState> | undefined => state.shipState ?? undefined;

export const getShipError = (state: State): HelmError | null => state.shipError;

export const getSystems = (
	state: State,
	_shipId: number
): SystemComponentResponse[] | undefined => state.systems.systems ?? undefined;

export const getSystemsError = (state: State): HelmError | null =>
	state.systems.error;

export const getEdits = (state: State): Partial<ShipState> | null =>
	state.edits.ship;

export const isSubmitting = (state: State): boolean => state.edits.isSubmitting;

export const getEditError = (state: State): HelmError | null =>
	state.edits.error;

/**
 * @throws {HelmError} When ship, systems, a required slot, or its preloaded product is missing.
 */
export const getShipWithLoadout = createRegistrySelector(
	(select) =>
		(state: State, _shipId: number): ShipLoadout => {
			return expectLoadout(state, select);
		}
);

/**
 * @throws {HelmError} When ship, systems, a required slot, or its preloaded product is missing.
 */
export const getSystemStats = createRegistrySelector((select) =>
	createSelector(
		(state: State, _shipId: number): SystemStats => {
			const { slots, products } = expectLoadout(state, select);

			return systemStats({
				core: {
					...products.core,
					life: slots.core.life,
					condition: slots.core.condition,
				},
				drive: { ...products.drive, condition: slots.drive.condition },
				sensor: {
					...products.sensor,
					condition: slots.sensor.condition,
				},
			});
		},
		(state: State) => {
			const ship = state.shipState;
			const { systems } = state.systems;

			if (!systems) {
				return [ship, systems];
			}

			try {
				const slots = getSystemSlots(systems);
				const products = select(productsStore);

				return [
					ship,
					systems,
					products.getPreloadedProduct(slots.core.product_id),
					products.getPreloadedProduct(slots.drive.product_id),
					products.getPreloadedProduct(slots.sensor.product_id),
					products.getPreloadedProduct(slots.shield.product_id),
					products.getPreloadedProduct(slots.nav.product_id),
				];
			} catch {
				return [ship, systems];
			}
		}
	)
);

export const getCargo = (state: State) => state.cargo;
export const getLoadout = (state: State) => state.loadout;
export const getCurrentShip = (state: State) => state.shipState;
