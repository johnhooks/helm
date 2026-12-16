import { log } from '@helm/core';
import { store as actionsStore } from '@helm/actions';
import { store as shipsStore } from '@helm/ships';
import type { Thunk, ThunkArgs } from '@helm/types';
import type { BroadcastEvent, BroadcastReplayResponse } from '../types';
import type { Action, LiveChannelError } from './types';
import type { store } from './index';

export function subscribeChannel(
	channel: string,
	cursor: number | null = null
): Action {
	return { type: 'SUBSCRIBE_CHANNEL', channel, cursor };
}

export function setChannelCursor(channel: string, cursor: number): Action {
	return { type: 'SET_CHANNEL_CURSOR', channel, cursor };
}

export function setChannelError(
	channel: string,
	error: LiveChannelError
): Action {
	return { type: 'SET_CHANNEL_ERROR', channel, error };
}

export function clearChannelError(channel: string): Action {
	return { type: 'CLEAR_CHANNEL_ERROR', channel };
}

export function setTransport(transport: 'heartbeat' | 'websocket'): Action {
	return { type: 'SET_TRANSPORT', transport };
}

type Context = ThunkArgs<Action, typeof store>;
const deliveries = new WeakMap<
	object,
	{ queue: Promise<void>; versions: Map<string, number> }
>();

// Serialize HTTP replay and socket delivery; async action reconciliation must not race.
function enqueue(
	context: Context,
	work: (versions: Map<string, number>) => Promise<void>
): Promise<void> {
	let delivery = deliveries.get(context.registry);
	if (!delivery) {
		delivery = { queue: Promise.resolve(), versions: new Map() };
		deliveries.set(context.registry, delivery);
	}
	const current = delivery;
	current.queue = current.queue
		.catch(() => {})
		.then(() => work(current.versions));
	return current.queue;
}

async function applyEvents(
	context: Context,
	events: BroadcastEvent[],
	versions: Map<string, number>
): Promise<void> {
	for (const event of [...events].sort((a, b) => a.id - b.id)) {
		if (event.id <= (context.select.getChannelCursor(event.channel) ?? 0)) {
			continue;
		}
		const resourceId =
			event.type === 'ship.action.updated'
				? event.payload.action.id
				: event.payload.ship_state.id;
		const key = `${event.channel}:${event.type}:${resourceId}`;
		// A newer power update can arrive before the refit it follows.
		const refitKey = key + ':loadout';
		if (
			event.type === 'ship.state.updated' &&
			event.payload.loadout_changed &&
			event.id > (versions.get(refitKey) ?? 0)
		) {
			const ships = context.registry.dispatch(shipsStore);
			ships.invalidateInventory();
			ships.invalidateResolution('getSystems', [resourceId]);
			versions.set(refitKey, event.id);
		}
		if (event.id <= (versions.get(key) ?? 0)) {
			continue;
		}
		switch (event.type) {
			case 'ship.action.updated':
				if (['mine', 'salvage'].includes(event.payload.action.type)) {
					context.registry.dispatch(shipsStore).invalidateInventory();
				}
				await context.registry
					.dispatch(actionsStore)
					.receiveActions([event.payload.action]);
				break;
			case 'ship.state.updated':
				await context.registry
					.dispatch(shipsStore)
					.receiveShipState(event.payload.ship_state);
				break;
		}
		versions.set(key, event.id);
	}
}

// Socket events never advance the replay cursor: an earlier event may still be missing.
export const receiveBroadcast =
	(event: BroadcastEvent): Thunk<Action, typeof store> =>
	(context) =>
		enqueue(context, (versions) => applyEvents(context, [event], versions));

export const receiveEventBatch =
	(response: BroadcastReplayResponse): Thunk<Action, typeof store> =>
	(context) =>
		enqueue(context, async (versions) => {
			if (response.error) {
				log.warn('live.events.error', response.error);
			}
			const events: BroadcastEvent[] = [];
			const cursors: Array<{ channel: string; cursor: number }> = [];
			for (const [channel, channelResponse] of Object.entries(
				response.channels ?? {}
			)) {
				if (channelResponse.error) {
					context.dispatch.setChannelError(
						channel,
						channelResponse.error
					);
					continue;
				}
				context.dispatch.clearChannelError(channel);
				if (typeof channelResponse.cursor === 'number') {
					cursors.push({ channel, cursor: channelResponse.cursor });
				}
				events.push(...(channelResponse.events ?? []));
			}
			await applyEvents(context, events, versions);
			for (const { channel, cursor } of cursors) {
				context.dispatch.setChannelCursor(channel, cursor);
			}
		});
