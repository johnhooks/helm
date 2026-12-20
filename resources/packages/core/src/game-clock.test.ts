import { afterEach, expect, it, vi } from 'vitest';
import apiFetch from '@wordpress/api-fetch';
import {
	gameNow,
	gameSpeed,
	realSeconds,
	refreshGameClock,
	setGameClock,
} from './game-clock';

vi.mock('@wordpress/api-fetch', () => ({ default: vi.fn() }));
afterEach(() => vi.restoreAllMocks());

it('follows server time through acceleration and recovery after sleep', async () => {
	const elapsed = vi.spyOn(performance, 'now').mockReturnValue(100);
	const server = '2026-01-01T00:00:00Z';
	const game = '2030-02-01T00:00:00Z';
	setGameClock({ server_time: server, game_time: game, speed: 60 });
	expect(realSeconds(300)).toBe(5);
	expect(realSeconds(301)).toBe(6);
	elapsed.mockReturnValue(5100);
	expect(gameNow()).toBe(Date.parse(game) + 300000);

	window.helm = {
		...window.helm,
		settings: { ...window.helm?.settings, shipId: 23 },
	};
	const resumed = '2030-02-01T09:00:00Z';
	vi.mocked(apiFetch).mockResolvedValue({
		clock: { server_time: server, game_time: resumed, speed: 1 },
	});
	await refreshGameClock();
	expect(apiFetch).toHaveBeenCalledWith({
		path: '/helm/v1/ships/23?_fields=clock',
		cache: 'no-store',
	});
	expect(gameSpeed()).toBe(1);
	expect(gameNow()).toBe(Date.parse(resumed));
});
