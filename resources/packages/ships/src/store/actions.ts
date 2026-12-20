import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { ErrorCode, HelmError, ServerErrorCode } from '@helm/errors';
import { store as productsStore } from '@helm/products';
import { LinkRel } from '@helm/types';
import type {
	ShipState,
	SystemComponentResponse,
	Thunk,
	ThunkArgs,
	WithRestLinks,
} from '@helm/types';
import type { Action, LoadoutState, ShipEmbeds } from './types';
import { fetchShipCargo } from '../cargo';
import { fetchLoadout, swapComponent } from '../loadout';
import type { LoadoutSnapshot } from '../loadout';
import type { store } from './index';

type StoreThunkArgs = ThunkArgs<Action, typeof store>;

export function receiveShip(ship: WithRestLinks<ShipState>): Action {
	return { type: 'RECEIVE_SHIP', ship };
}

export function receiveSystems(systems: SystemComponentResponse[]): Action {
	return { type: 'RECEIVE_SYSTEMS', systems };
}

export function receiveShipState(ship: WithRestLinks<ShipState>): Action {
	return { type: 'RECEIVE_SHIP_STATE', ship };
}

export function editShip(edits: Partial<ShipState>): Action {
	return { type: 'EDIT_SHIP', edits };
}

export const patchShip =
	(
		shipId: number,
		edits: Partial<ShipState>
	): ((args: StoreThunkArgs) => Promise<HelmError | null>) =>
	async ({ dispatch }) => {
		dispatch({ type: 'PATCH_SHIP_START', edits });

		try {
			const ship = await apiFetch<WithRestLinks<ShipState>>({
				path: `/helm/v1/ships/${shipId}`,
				method: 'PATCH',
				data: edits,
			});

			dispatch({ type: 'PATCH_SHIP_FINISHED', ship });
			return null;
		} catch (error) {
			const safeError = HelmError.safe(
				ErrorCode.ShipsPatchFailed,
				__('Ship link failed to update ship configuration', 'helm'),
				await HelmError.asyncFrom(error)
			);

			dispatch({ type: 'PATCH_SHIP_FAILED', error: safeError });
			return safeError;
		}
	};

export const receiveLoadout =
	(snapshot: LoadoutSnapshot, swapped = false): Thunk<Action, typeof store> =>
	async ({ dispatch, registry }) => {
		// Selectors expect all products to be present as soon as slots change.
		registry
			.dispatch(productsStore)
			.receiveProducts(snapshot.fitted.map((item) => item.product));
		dispatch({ type: 'RECEIVE_LOADOUT', snapshot, swapped });
	};

export const receiveShipEmbeds =
	(embedded: ShipEmbeds): Thunk<Action, typeof store> =>
	async ({ dispatch, registry }) => {
		// WordPress wraps each linked collection as one embedded resource.
		const collections = embedded[LinkRel.Systems];
		if (!collections) {
			return;
		}
		// A successful ship response can contain a failed systems subrequest.
		if (!collections.every(Array.isArray)) {
			dispatch({
				type: 'FETCH_SYSTEMS_FAILED',
				error: HelmError.safe(
					ErrorCode.ShipsSystemsInvalidResponse,
					__(
						'Ship link failed to retrieve system components',
						'helm'
					),
					collections.find((value) => !Array.isArray(value))
				),
			});
			return;
		}
		const systems = collections.flat();
		const products = systems
			.map((system) => system._embedded?.[LinkRel.Product]?.[0])
			.filter((p): p is NonNullable<typeof p> => p !== undefined);

		if (products.length > 0) {
			registry.dispatch(productsStore).receiveProducts(products);
		}
		dispatch(receiveSystems(systems));
	};

// Replace both caches in one dispatch. A broadcast without a replacement
// leaves an in-flight swap pending until its request settles.
export function invalidateInventory(loadout?: LoadoutState | null): Action {
	return { type: 'INVALIDATE_INVENTORY', loadout };
}

// The store owns in-flight requests. A replacement or invalidation changes the
// entry identity so a late response cannot revive an obsolete snapshot.
function withTimeout<T>(request: (signal: AbortSignal) => Promise<T>) {
	const controller = new AbortController();
	const timeout = setTimeout(() => controller.abort(), 30000);
	return request(controller.signal).finally(() => clearTimeout(timeout));
}

export const loadCargo =
	(shipId: number, refresh = false): Thunk<Action, typeof store> =>
	async ({ dispatch, select }) => {
		if (!refresh && select.getCargo()?.shipId === shipId) {
			return;
		}
		const cargo = { shipId };
		dispatch({ type: 'SET_CARGO', cargo });
		try {
			const items = await withTimeout((signal) =>
				fetchShipCargo(shipId, signal)
			);
			if (select.getCargo() === cargo) {
				dispatch({ type: 'SET_CARGO', cargo: { shipId, items } });
			}
		} catch (failure) {
			const error = HelmError.safe(
				ErrorCode.ShipsInvalidResponse,
				__('Unable to load cargo.', 'helm'),
				await HelmError.asyncFrom(failure)
			);
			if (select.getCargo() === cargo) {
				dispatch({ type: 'SET_CARGO', cargo: { shipId, error } });
			}
		}
	};

// Only loadout errors from Origin carry a message intended for this screen.
async function inventoryError(
	failure: unknown,
	code: ErrorCode,
	fallback: string
) {
	const cause = await HelmError.asyncFrom(failure);
	if (
		cause.isSafe &&
		cause.detail &&
		(cause.message === ServerErrorCode.LoadoutConflict ||
			cause.message === ServerErrorCode.LoadoutBusy ||
			cause.message === ServerErrorCode.LoadoutUnavailable)
	) {
		return cause;
	}
	return HelmError.safe(code, fallback, cause);
}

export const loadInventory =
	(shipId: number, refresh = false): Thunk<Action, typeof store> =>
	async ({ dispatch, select }) => {
		const cached = select.getLoadout();
		if (cached?.saving || (!refresh && cached?.shipId === shipId)) {
			return;
		}
		const loadout = { shipId };
		if (refresh) {
			dispatch.invalidateInventory(loadout);
		} else {
			dispatch({ type: 'SET_LOADOUT', loadout });
		}

		try {
			const data = await withTimeout((signal) =>
				fetchLoadout(shipId, signal)
			);
			if (select.getLoadout() !== loadout) {
				return;
			}
			const ship = select.getCurrentShip();
			if (
				!ship ||
				ship.id !== shipId ||
				Date.parse(data.ship.updated_at) < Date.parse(ship.updated_at)
			) {
				throw new HelmError(
					ErrorCode.ShipsInvalidResponse,
					'Outdated loadout'
				);
			}
			await dispatch.receiveLoadout(data);
		} catch (failure) {
			const error = await inventoryError(
				failure,
				ErrorCode.ShipsLoadoutFailed,
				__(
					'Unable to load all ship systems. Refresh to try again.',
					'helm'
				)
			);
			if (select.getLoadout() === loadout) {
				dispatch({
					type: 'SET_LOADOUT',
					loadout: { ...loadout, error },
				});
			}
		}
	};

export const refit =
	(
		snapshot: LoadoutSnapshot,
		slot: string,
		inventoryId: number
	): ((args: StoreThunkArgs) => Promise<boolean>) =>
	async ({ dispatch, select }) => {
		const current = select.getLoadout();
		const replacement = snapshot.spares.find(
			(item) => item.id === inventoryId
		);
		if (
			!replacement ||
			replacement.product.type !== slot ||
			current?.snapshot !== snapshot ||
			current.saving ||
			current.error ||
			snapshot.ship.current_action_id
		) {
			return false;
		}
		dispatch({
			type: 'SET_LOADOUT',
			loadout: { ...current, saving: true },
		});

		try {
			const data = await withTimeout((signal) =>
				swapComponent(snapshot, slot, replacement, signal)
			);
			const ship = select.getCurrentShip();
			if (
				!ship ||
				ship.id !== data.ship.id ||
				Date.parse(data.ship.updated_at) < Date.parse(ship.updated_at)
			) {
				throw new HelmError(
					ErrorCode.ShipsInvalidResponse,
					'Stale response'
				);
			}
			if (select.getLoadout()?.stale) {
				// A concurrent broadcast may be for our swap or another pilot session.
				dispatch.invalidateInventory(null);
				return false;
			}
			await dispatch.receiveLoadout(data, true);
			return true;
		} catch (failure) {
			const error = await inventoryError(
				failure,
				ErrorCode.ShipsRefitFailed,
				__(
					'Swap unconfirmed. Refresh to check the fitted component.',
					'helm'
				)
			);
			// Origin may have committed the swap before the connection failed.
			dispatch.invalidateInventory({ ...current, stale: true, error });
			return false;
		}
	};
