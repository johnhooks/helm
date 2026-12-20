import apiFetch from '@wordpress/api-fetch';
import { log } from '../../logger/src';

export interface ClockSample {
	server_time: string;
	game_time: string;
	speed: number;
}

let anchor: { game: number; received: number; speed: number } | undefined;

export function setGameClock(sample: ClockSample) {
	anchor = {
		game: Date.parse(sample.game_time),
		received: performance.now(),
		speed: sample.speed,
	};
}

// Only elapsed time since the server sample belongs to the browser.
export function gameNow() {
	return anchor
		? anchor.game + (performance.now() - anchor.received) * anchor.speed
		: Date.now();
}

export function gameSpeed() {
	return anchor?.speed ?? 1;
}

export function realSeconds(gameSeconds: number) {
	return Math.ceil(gameSeconds / gameSpeed());
}

let refreshing = false;

// Replayed events describe past checkpoints. Always sample a fresh owner read.
export async function refreshGameClock() {
	const id = window.helm?.settings?.shipId;
	if (!anchor || !id || refreshing) {
		return;
	}
	refreshing = true;
	try {
		const { clock } = await apiFetch<{ clock: ClockSample }>({
			path: '/helm/v1/ships/' + id + '?_fields=clock',
			cache: 'no-store',
		});
		setGameClock(clock);
	} catch (error) {
		log.warn('clock.refresh_failed', { error, ship_id: id });
	} finally {
		refreshing = false;
	}
}
