import { dispatch, select } from '@wordpress/data';
import { log } from '@helm/core';
import { store } from './store';
import type { BroadcastReplayRequest, BroadcastReplayResponse } from './types';

declare const jQuery:
	| undefined
	| ((target: Document) => {
			on: (event: string, handler: (...args: unknown[]) => void) => void;
	  });

declare const wp: undefined | { heartbeat?: { connectNow?: () => void } };

const RESUME_HEARTBEAT_AFTER_MS = 60_000;
let lastHeartbeatAt = Date.now();

function requestResumeHeartbeat(reason: string): void {
	const elapsed = Date.now() - lastHeartbeatAt;
	if (elapsed < RESUME_HEARTBEAT_AFTER_MS) {
		return;
	}

	const heartbeat = typeof wp !== 'undefined' ? wp.heartbeat : undefined;
	if (typeof heartbeat?.connectNow === 'function') {
		heartbeat.connectNow();
		log.debug('live.heartbeat.connect_now', { reason });
	}
}

function registerResumeHeartbeatTrigger(): void {
	document.addEventListener('visibilitychange', () => {
		if (!document.hidden) {
			requestResumeHeartbeat('visibilitychange');
		}
	});

	window.addEventListener('focus', () => {
		requestResumeHeartbeat('focus');
	});

	window.addEventListener('pageshow', () => {
		requestResumeHeartbeat('pageshow');
	});
}

export function registerHeartbeatTransport(): void {
	if (window.helm?.settings?.reverb || typeof jQuery === 'undefined') {
		return;
	}

	registerResumeHeartbeatTrigger();

	jQuery(document).on('heartbeat-send', (...args: unknown[]) => {
		const data = args[1] as Record<string, unknown>;
		const request = select(
			store
		).getReplayRequest() as BroadcastReplayRequest | null;

		if (!request) {
			return;
		}

		data.helm_broadcast = request;
		log.debug('live.heartbeat.send', request);
	});

	jQuery(document).on('heartbeat-tick', (...args: unknown[]) => {
		const data = args[1] as Record<string, unknown>;
		const response = data.helm_broadcast as
			| BroadcastReplayResponse
			| undefined;

		if (!response) {
			log.debug('live.heartbeat.tick', { skipped: true });
			return;
		}

		lastHeartbeatAt = Date.now();
		dispatch(store).receiveEventBatch(response);

		log.debug('live.heartbeat.tick', {
			channels: Object.keys(response.channels ?? {}).length,
		});
	});
}
