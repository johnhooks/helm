import apiFetch from '@wordpress/api-fetch';
import { dispatch, select } from '@wordpress/data';
import { log } from '@helm/core';
import { store } from '../store';
import type { BroadcastReplayResponse, WpRestErrorResponse } from '../types';

const RECOVERY_TIMEOUT_MS = 10_000;

async function fetchReplay(
	signal: AbortSignal
): Promise<BroadcastReplayResponse> {
	// WordPress nonce refresh may ignore the fetch signal, so also bound the promise.
	const aborted = new Promise<never>((_resolve, reject) => {
		signal.addEventListener(
			'abort',
			() => reject(new DOMException('Replay aborted', 'AbortError')),
			{ once: true }
		);
	});
	return Promise.race([
		apiFetch<BroadcastReplayResponse>({
			path: '/helm/v1/broadcast/events',
			method: 'POST',
			data: select(store).getReplayRequest(),
			signal,
		}),
		aborted,
	]);
}

// Serialize catch-up requests and apply each page before advancing its cursor.
export function createWebsocketReplay(onForbidden: () => void) {
	let disposed = false;
	let running = false;
	let requested = false;
	let activeRequest: AbortController | undefined;

	async function replay(): Promise<void> {
		requested = true;
		if (disposed || running) {
			return;
		}
		running = true;
		try {
			do {
				requested = false;
				if (!select(store).getReplayRequest()) {
					break;
				}
				const controller = new AbortController();
				activeRequest = controller;
				const timeout = window.setTimeout(
					() => controller.abort(),
					RECOVERY_TIMEOUT_MS
				);
				let response: BroadcastReplayResponse;
				try {
					response = await fetchReplay(controller.signal);
				} finally {
					window.clearTimeout(timeout);
					activeRequest = undefined;
				}
				if (disposed) {
					return;
				}
				await dispatch(store).receiveEventBatch(response);
				const channels = Object.values(response.channels ?? {});
				const error =
					channels.find(
						(channel) => channel.error?.data?.status === 403
					)?.error ??
					response.error ??
					channels.find((channel) => channel.error)?.error;
				if (error) {
					throw error;
				}
				requested ||= channels.some((channel) => channel.has_more);
			} while (requested && !disposed);
		} catch (error) {
			if (!disposed) {
				const status = (error as WpRestErrorResponse | undefined)?.data
					?.status;
				if (status === 401 || status === 403) {
					onForbidden();
				}
				log.warn('live.websocket.recovery_failed', { error });
			}
		} finally {
			running = false;
		}
	}

	return {
		replay,
		dispose: () => {
			disposed = true;
			activeRequest?.abort();
		},
	};
}
