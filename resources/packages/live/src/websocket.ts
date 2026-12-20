import { dispatch, select, subscribe } from '@wordpress/data';
import { log, refreshGameClock } from '@helm/core';
import { store } from './store';
import { createWebsocketClient } from './websocket/client';
import { createWebsocketReplay } from './websocket/replay';
import type { BroadcastEvent } from './types';

const RESUME_DEBOUNCE_MS = 500;

// Receive pushed updates and recover missed events through REST, without polling Heartbeat.
export function registerWebsocketTransport(): (() => void) | undefined {
	const settings = window.helm?.settings?.reverb;
	if (!settings) {
		return;
	}
	const { client, echo } = createWebsocketClient(settings);
	const channels = new Set<string>();
	const ready = new Set<string>();
	let disposed = false;
	let connected = false;
	let resumeTimer: number | undefined;
	function cancelResume(): void {
		window.clearTimeout(resumeTimer);
		resumeTimer = undefined;
	}
	const disconnect = () => {
		ready.clear();
		client.disconnect();
	};
	const recovery = createWebsocketReplay(disconnect);

	function receive(channel: string, event: BroadcastEvent): void {
		if (disposed || !ready.has(channel) || event.channel !== channel) {
			return;
		}
		dispatch(store)
			.receiveBroadcast(event)
			.catch((error) => {
				if (!disposed) {
					log.warn('live.websocket.delivery_failed', { error });
					void recovery.replay();
				}
			});
	}

	function syncChannels(): void {
		for (const channel of select(store).getSubscribedChannels()) {
			if (channels.has(channel)) {
				continue;
			}
			channels.add(channel);
			echo.private(channel.replace(/^private-/, ''))
				.listen('.helm.broadcast', (event: BroadcastEvent) =>
					receive(channel, event)
				)
				.listen(
					'.helm.broadcast.available',
					() => void recovery.replay()
				)
				.subscribed(() => {
					cancelResume();
					ready.add(channel);
					void recovery.replay();
				})
				.error((error: unknown) => {
					ready.delete(channel);
					log.warn('live.websocket.subscription_failed', {
						channel,
						error,
					});
				});
		}
	}

	function onState({ current }: { current: string }): void {
		if (current !== 'connected') {
			ready.clear();
			return;
		}
		if (connected) {
			void refreshGameClock();
		}
		connected = true;
	}

	function recover(): void {
		cancelResume();
		if (client.connection.state !== 'connected' || channels.size === 0) {
			return;
		}
		if (ready.size === channels.size) {
			void recovery.replay();
		} else {
			// Retry failed subscription authorization while the socket is still connected.
			disconnect();
			client.connect();
		}
	}

	const onResume = () => {
		cancelResume();
		if (!document.hidden) {
			resumeTimer = window.setTimeout(() => {
				resumeTimer = undefined;
				if (!document.hidden) {
					recover();
				}
			}, RESUME_DEBOUNCE_MS);
		}
	};
	client.connection.bind('state_change', onState);
	const unsubscribe = subscribe(syncChannels, store);
	syncChannels();
	// A server-side publication can fail even while this socket remains connected.
	const timer = window.setInterval(recover, 60_000);
	document.addEventListener('visibilitychange', onResume);
	window.addEventListener('focus', onResume);
	return () => {
		disposed = true;
		cancelResume();
		recovery.dispose();
		unsubscribe();
		window.clearInterval(timer);
		document.removeEventListener('visibilitychange', onResume);
		window.removeEventListener('focus', onResume);
		client.connection.unbind('state_change', onState);
		echo.disconnect();
	};
}
