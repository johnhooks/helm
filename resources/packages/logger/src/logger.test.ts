import { afterEach, expect, it, vi } from 'vitest';

afterEach(() => {
	vi.restoreAllMocks();
	vi.unstubAllGlobals();
	vi.resetModules();
});

it.each([true, false])(
	'defaults to errors with debug set to %s',
	async (debug) => {
		vi.stubGlobal('window', { helm: { settings: { debug } } });
		const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
		const error = vi.spyOn(console, 'error').mockImplementation(() => {});
		const { log, getLevel } = await import('./logger');
		expect(getLevel()).toBe('error');
		log.warn('hidden');
		log.error('failure');
		expect(warn).not.toHaveBeenCalled();
		expect(error).toHaveBeenCalledWith('[helm] failure');
	}
);

it('only honors a saved debug preference when WordPress debugging is enabled', async () => {
	const settings = { debug: false };
	vi.stubGlobal('window', {
		helm: { settings },
		localStorage: { getItem: () => 'debug' },
	});
	const { getLevel } = await import('./logger');
	expect(getLevel()).toBe('error');
	settings.debug = true;
	expect(getLevel()).toBe('debug');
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
