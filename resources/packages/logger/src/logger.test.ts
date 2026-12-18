import { afterEach, expect, it, vi } from 'vitest';

afterEach(() => {
	vi.restoreAllMocks();
	vi.unstubAllGlobals();
	vi.resetModules();
});

it('persists the console threshold without filtering log subscribers', async () => {
	const storage = new Map<string, string>();
	vi.stubGlobal('window', {
		helm: { settings: { debug: true } },
		localStorage: {
			getItem: storage.get.bind(storage),
			setItem: storage.set.bind(storage),
		},
	});
	const info = vi.spyOn(console, 'info').mockImplementation(() => {});
	const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
	const logger = await import('./logger');
	logger.setLevel('warn');
	vi.resetModules();
	const { getLevel, log, subscribeLogs } = await import('./logger');
	expect(getLevel()).toBe('warn');
	const listener = vi.fn();
	subscribeLogs(listener);
	log.info('hidden');
	log.warn('visible');
	expect(listener).toHaveBeenCalledTimes(2);
	expect(info).not.toHaveBeenCalled();
	expect(warn).toHaveBeenCalledOnce();
});
