import type {
	BroadcastReplayRequest,
	BroadcastReplayResponse,
	WpRestErrorResponse,
} from '../types';

export type LiveChannelError = WpRestErrorResponse;

export interface LiveChannelState {
	cursor: number | null;
	error: LiveChannelError | null;
}

export interface State {
	channels: Record<string, LiveChannelState>;
	transport?: 'heartbeat' | 'websocket';
}

export type Action =
	| { type: 'SUBSCRIBE_CHANNEL'; channel: string; cursor: number | null }
	| { type: 'SET_CHANNEL_CURSOR'; channel: string; cursor: number }
	| { type: 'SET_CHANNEL_ERROR'; channel: string; error: LiveChannelError }
	| { type: 'CLEAR_CHANNEL_ERROR'; channel: string }
	| { type: 'SET_TRANSPORT'; transport: 'heartbeat' | 'websocket' };

export type { BroadcastReplayRequest, BroadcastReplayResponse };
