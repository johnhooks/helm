import type { BroadcastReplayRequest } from '../types';
import type { LiveChannelError, State } from './types';

export function getSubscribedChannels(state: State): string[] {
	return Object.keys(state.channels);
}

export function getChannelCursor(state: State, channel: string): number | null {
	return state.channels[channel]?.cursor ?? null;
}

export function getChannelError(
	state: State,
	channel: string
): LiveChannelError | null {
	return state.channels[channel]?.error ?? null;
}

export function getReplayRequest(state: State): BroadcastReplayRequest | null {
	const channels = Object.fromEntries(
		Object.entries(state.channels).map(([channel, channelState]) => [
			channel,
			channelState.cursor,
		])
	);

	return Object.keys(channels).length > 0 ? { channels } : null;
}

export function getTransport(state: State): 'heartbeat' | 'websocket' {
	return state.transport ?? 'heartbeat';
}
