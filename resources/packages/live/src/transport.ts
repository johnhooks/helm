import { dispatch } from '@wordpress/data';
import { store } from './store';
import { registerHeartbeatTransport } from './heartbeat';
import { registerWebsocketTransport } from './websocket';

// Choose one transport for the lifetime of the page.
export function registerLiveTransport(): (() => void) | undefined {
	const settings = window.helm?.settings;
	if (settings?.shipId) {
		const channel = `private-ship.${settings.shipId}`;
		dispatch(store).subscribeChannel(
			channel,
			settings.liveCursors?.[channel] ?? null
		);
	}

	if (settings?.reverb) {
		dispatch(store).setTransport('websocket');
		return registerWebsocketTransport();
	}

	dispatch(store).setTransport('heartbeat');
	registerHeartbeatTransport();
}
