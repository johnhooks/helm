import { describe, expect, it, vi } from 'vitest';
import { log } from '@helm/core';
import { store as actionsStore } from '@helm/actions';
import { store as shipsStore } from '@helm/ships';
import { receiveBroadcast, receiveEventBatch } from './actions';
import type { ShipActionUpdatedEvent } from '../types';

vi.mock('@helm/core', () => ({
	log: {
		warn: vi.fn(),
	},
}));

describe('live actions', () => {
	it('updates cursors and dispatches broadcast events to owning stores', async () => {
		const dispatchAction = Object.assign(vi.fn(), {
			clearChannelError: vi.fn((channel: string) =>
				dispatchAction({ type: 'CLEAR_CHANNEL_ERROR', channel })
			),
			setChannelCursor: vi.fn((channel: string, cursor: number) =>
				dispatchAction({ type: 'SET_CHANNEL_CURSOR', channel, cursor })
			),
			setChannelError: vi.fn((channel: string, error: unknown) =>
				dispatchAction({ type: 'SET_CHANNEL_ERROR', channel, error })
			),
		});
		const receiveActions = vi.fn();
		const receiveShipState = vi.fn();
		const registry = {
			dispatch: vi.fn((store) => {
				if (store === actionsStore) {
					return { receiveActions };
				}
				if (store === shipsStore) {
					return { receiveShipState };
				}
				throw new Error('Unexpected store');
			}),
		};
		const action = {
			id: 10,
			ship_post_id: 45,
			type: 'survey',
			status: 'running',
			params: {},
			result: null,
			deferred_until: null,
			created_at: '2026-06-07T12:00:00+00:00',
			updated_at: '2026-06-07T12:00:00+00:00',
		} as const;
		const shipState = {
			id: 45,
			power_mode: 'normal',
			power_full_at: null,
			power_max: 100,
			shields_full_at: null,
			shields_max: 100,
			hull_integrity: 100,
			hull_max: 100,
			node_id: 1,
			current_action_id: 10,
			created_at: '2026-06-07T12:00:00+00:00',
			updated_at: '2026-06-07T12:00:00+00:00',
		};

		await receiveEventBatch({
			channels: {
				'private-ship.45': {
					cursor: 6,
					events: [
						{
							id: 6,
							channel: 'private-ship.45',
							type: 'ship.state.updated',
							payload: { ship_state: shipState },
						},
						{
							id: 5,
							channel: 'private-ship.45',
							type: 'ship.action.updated',
							payload: { action },
							created_at: '2026-06-07T12:00:01+00:00',
						},
					],
				},
			},
		})({
			dispatch: dispatchAction,
			registry,
			select: { getChannelCursor: () => 0 },
		} as never);

		expect(dispatchAction).toHaveBeenCalledWith({
			type: 'CLEAR_CHANNEL_ERROR',
			channel: 'private-ship.45',
		});
		expect(dispatchAction).toHaveBeenCalledWith({
			type: 'SET_CHANNEL_CURSOR',
			channel: 'private-ship.45',
			cursor: 6,
		});
		expect(receiveActions).toHaveBeenCalledWith([action]);
		expect(receiveShipState).toHaveBeenCalledWith(shipState);
	});

	it('logs top-level event errors', async () => {
		const dispatchAction = Object.assign(vi.fn(), {
			clearChannelError: vi.fn(),
			setChannelCursor: vi.fn(),
			setChannelError: vi.fn(),
		});
		const registry = { dispatch: vi.fn() };
		const error = {
			code: 'helm.broadcast.too_many_channels',
			message: 'Too many channels',
			data: { status: 400 },
		};

		await receiveEventBatch({ channels: {}, error })({
			dispatch: dispatchAction,
			registry,
		} as never);

		expect(log.warn).toHaveBeenCalledWith('live.events.error', error);
	});
});

describe('direct delivery and replay', () => {
	const event = (id: number, actionId = 10) =>
		({
			id,
			channel: 'private-ship.45',
			type: 'ship.action.updated',
			payload: { action: { id: actionId, ship_post_id: 45 } },
		}) as ShipActionUpdatedEvent;
	function context() {
		const receive = vi.fn().mockResolvedValue(undefined);
		const dispatch = {
			setChannelCursor: vi.fn(),
			clearChannelError: vi.fn(),
			setChannelError: vi.fn(),
		};
		return {
			receive,
			context: {
				select: { getChannelCursor: () => 0 },
				dispatch,
				registry: { dispatch: () => ({ receiveActions: receive }) },
			},
		};
	}
	it('injects an action without fetching or moving the replay cursor', async () => {
		const test = context();
		await receiveBroadcast(event(8))(test.context as never);
		expect(test.receive).toHaveBeenCalledWith([event(8).payload.action]);
		expect(test.context.dispatch.setChannelCursor).not.toHaveBeenCalled();
	});
	it('does not replay stale snapshots but still recovers earlier events for other actions', async () => {
		const test = context();
		await receiveBroadcast(event(8))(test.context as never);
		await receiveEventBatch({
			channels: {
				'private-ship.45': {
					cursor: 8,
					events: [event(6), event(7, 11), event(8)],
				},
			},
		})(test.context as never);
		expect(test.receive.mock.calls).toEqual([
			[[event(8).payload.action]],
			[[event(7, 11).payload.action]],
		]);
		expect(test.context.dispatch.setChannelCursor).toHaveBeenCalledWith(
			'private-ship.45',
			8
		);
	});
	it('keeps the cursor on failure and retries the failed update', async () => {
		const test = context();
		test.receive.mockRejectedValueOnce(new Error('reconciliation failed'));
		const response = {
			channels: { 'private-ship.45': { cursor: 8, events: [event(8)] } },
		};
		await expect(
			receiveEventBatch(response)(test.context as never)
		).rejects.toThrow('reconciliation failed');
		expect(test.context.dispatch.setChannelCursor).not.toHaveBeenCalled();
		await receiveEventBatch(response)(test.context as never);
		expect(test.receive).toHaveBeenCalledTimes(2);
	});
	it('serializes socket and HTTP updates across asynchronous reconciliation', async () => {
		const test = context();
		let release!: () => void;
		test.receive.mockImplementationOnce(
			() =>
				new Promise<void>((resolve) => {
					release = resolve;
				})
		);
		const first = receiveBroadcast(event(8))(test.context as never);
		const second = receiveBroadcast(event(9))(test.context as never);
		await vi.waitFor(() => expect(test.receive).toHaveBeenCalledTimes(1));
		release();
		await Promise.all([first, second]);
		expect(test.receive).toHaveBeenCalledTimes(2);
	});
	it('ignores delayed socket events already covered by the loaded channel cursor', async () => {
		const test = context();
		test.context.select.getChannelCursor = () => 10;
		await receiveBroadcast(event(8))(test.context as never);
		expect(test.receive).not.toHaveBeenCalled();
	});
});

it('refreshes fitted systems for a late refit without rewinding the newer ship state', async () => {
	const ships = {
		invalidateInventory: vi.fn(),
		invalidateResolution: vi.fn(),
		receiveShipState: vi.fn(),
	};
	const context = {
		select: { getChannelCursor: () => 0 },
		registry: { dispatch: () => ships },
	};
	const send = (id: number, changed = false) =>
		receiveBroadcast({
			type: 'ship.state.updated',
			id,
			channel: 'private-ship.45',
			payload: {
				ship_state: { id: 45 } as never,
				loadout_changed: changed,
			},
		})(context as never);
	await send(18);
	await send(17, true);
	await send(17, true);
	expect(ships.receiveShipState).toHaveBeenCalledOnce();
	expect(ships.invalidateInventory).toHaveBeenCalledOnce();
	expect(ships.invalidateResolution).toHaveBeenCalledWith('getSystems', [45]);
});
