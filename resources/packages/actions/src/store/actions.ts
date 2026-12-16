import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { assert, ErrorCode, HelmError } from '@helm/errors';
import { store as navStore } from '@helm/nav';
import { store as shipsStore } from '@helm/ships';
import type { Thunk } from '@helm/types';
import { isFulfilled, isJump, isScanRoute } from '../guards';
import type { Action, DraftAction, ShipAction, ShipActionType } from './types';
import type { store } from './index';
import { createIndexQueryId } from './utils';
import li from 'li';

export const createAction =
	(
		shipId: number,
		actionType: ShipActionType,
		params: DraftAction['params'] = {}
	): Thunk<Action, typeof store> =>
	async ({ dispatch }) => {
		dispatch({ type: 'CREATE_ACTION_START' });

		try {
			const action = await apiFetch<ShipAction>({
				path: `/helm/v1/ships/${shipId}/actions`,
				method: 'POST',
				data: { type: actionType, params },
			});

			dispatch({ type: 'CREATE_ACTION_FINISHED', action });
		} catch (error) {
			dispatch({
				type: 'CREATE_ACTION_FAILED',
				error: HelmError.safe(
					ErrorCode.ActionsCreateFailed,
					__(
						'Ship link failed to dispatch the requested action',
						'helm'
					),
					await HelmError.asyncFrom(error)
				),
			});
		}
	};

/**
 * Apply the authoritative cancellation and refresh ship availability without waiting for a broadcast.
 */
export const cancelAction =
	(actionId: number): Thunk<Action, typeof store> =>
	async ({ dispatch, registry }) => {
		const action = await apiFetch<ShipAction>({
			path: `/helm/v1/actions/${actionId}/cancel`,
			method: 'POST',
		});
		dispatch.receiveActions([action]);
		registry
			.dispatch(shipsStore)
			.invalidateResolution('getShip', [action.ship_post_id]);
	};

export function receiveAction(action: ShipAction): Action {
	return { type: 'RECEIVE_ACTION', action };
}

export const receiveActions =
	(actions: ShipAction[]): Thunk<Action, typeof store> =>
	async ({ dispatch, registry }) => {
		dispatch({ type: 'RECEIVE_ACTIONS', actions });

		// A fulfilled jump has moved ship.node_id and burned core life on the
		// server. Invalidate the ship resolver so the next read refetches.
		const refreshedShipIds = new Set<number>();
		const discoveredEdgeIds = new Set<number>();
		for (const action of actions) {
			if (isJump(action) && isFulfilled(action)) {
				refreshedShipIds.add(action.ship_post_id);
			}
			if (isScanRoute(action) && action.result) {
				for (const edgeId of action.result.discovered_edge_ids ?? []) {
					discoveredEdgeIds.add(edgeId);
				}
			}
		}
		for (const shipId of refreshedShipIds) {
			const ships = registry.dispatch(shipsStore);
			ships.invalidateResolution('getShip', [shipId]);
			ships.invalidateResolution('getSystems', [shipId]);
		}
		if (discoveredEdgeIds.size > 0) {
			await registry
				.dispatch(navStore)
				.syncUserEdgesByIds([...discoveredEdgeIds]);
		}
	};

export function draftCreate(action: DraftAction): Action {
	return { type: 'CREATE_DRAFT', action };
}

export function clearDraft(): Action {
	return { type: 'CLEAR_DRAFT' };
}

/**
 * Submit the current draft action for the given ship.
 *
 * @throws {HelmError} If no draft exists.
 */
export const submitDraft =
	(shipId: number): Thunk<Action, typeof store> =>
	async ({ dispatch, select }) => {
		const draft = select.getDraft();
		assert(
			draft,
			ErrorCode.ActionsNoDraft,
			'submitDraft called without a draft'
		);

		dispatch.createAction(shipId, draft.type, draft.params);
	};

export const refreshLog =
	(shipId: number): Thunk<Action, typeof store> =>
	async ({ dispatch }) => {
		dispatch.invalidateResolution('getActions', [shipId]);
	};

export const loadMore =
	(shipId: number): Thunk<Action, typeof store> =>
	async ({ dispatch, select }) => {
		const meta = select.getQueryMeta(shipId);

		// No next page or already loading — skip.
		if (!meta?.next || meta.isLoading) {
			return;
		}

		const queryId = createIndexQueryId(shipId);
		dispatch({ type: 'LOAD_MORE_START', queryId });

		try {
			const response = await apiFetch({
				url: meta.next,
				parse: false as const,
			});

			const actions = (await response.json()) as ShipAction[];
			const linkHeader = response.headers.get('Link');
			const links = linkHeader
				? (li.parse(linkHeader) as Record<string, string>)
				: {};

			dispatch({
				type: 'LOAD_MORE_FINISHED',
				queryId,
				actions,
				next: links.next ?? null,
			});
		} catch (error) {
			dispatch({
				type: 'LOAD_MORE_FAILED',
				queryId,
				error: HelmError.safe(
					ErrorCode.ActionsInvalidResponse,
					__('Ship link failed to retrieve the ship log', 'helm'),
					await HelmError.asyncFrom(error)
				),
			});
		}
	};
