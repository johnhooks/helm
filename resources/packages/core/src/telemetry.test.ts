import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import apiFetch from '@wordpress/api-fetch';
import { initializeTelemetry, serializeDiagnostic } from './telemetry';
import { log } from '../../logger/src';

vi.mock('@wordpress/api-fetch', () => ({
	default: Object.assign(vi.fn(), { use: vi.fn() }),
}));

let stop: () => void;
beforeEach(() => {
	vi.clearAllMocks();
	vi.mocked(apiFetch).mockResolvedValue({ accepted: true });
	stop = initializeTelemetry();
});
afterEach(() => {
	stop();
	vi.restoreAllMocks();
});

describe('browser telemetry', () => {
	it('reports error stacks and nested causes once per minute without reporting ordinary logs', () => {
		const script = document.createElement('script');
		script.type = 'application/json';
		script.id = 'helm-core-js';
		script.src =
			'https://helm.test/build/core.js?ver=build123&nonce=private';
		vi.spyOn(document, 'getElementById').mockReturnValue(script);
		const error = new TypeError('Ship projection failed', {
			cause: new Error('Technical cause'),
		});
		log.error('client.render_failed', {
			error,
			component_stack: 'at ShipPanel',
			password: 'private',
		});
		log.error('client.render_failed', {
			error,
			component_stack: 'at ShipPanel',
			password: 'private',
		});
		log.info('normal activity');
		expect(apiFetch).toHaveBeenCalledTimes(1);
		const report = vi.mocked(apiFetch).mock.calls[0][0];
		expect(report.path).toBe('/helm/v1/telemetry/errors');
		expect(report.method).toBe('POST');
		expect(report.data).toMatchObject({
			build: 'build123',
			details: {
				password: 'private',
				component_stack: 'at ShipPanel',
				error: {
					name: 'TypeError',
					message: 'Ship projection failed',
					cause: { message: 'Technical cause' },
				},
			},
		});
		expect(JSON.stringify(report.data)).toContain('telemetry.test.ts');
		expect(report.data).not.toHaveProperty('nonce');
	});

	it('captures failed requests without consuming Response bodies, skipping aborts and telemetry failures', async () => {
		const middleware = vi.mocked(apiFetch.use).mock.calls[0][0];
		const error = new Response('private response body', { status: 502 });
		await expect(
			middleware({ path: '/helm/v1/ships/42?nonce=private' }, () =>
				Promise.reject(error)
			)
		).rejects.toBe(error);
		expect(error.bodyUsed).toBe(false);
		expect(apiFetch).toHaveBeenCalledOnce();
		expect(vi.mocked(apiFetch).mock.calls[0][0].data).toMatchObject({
			details: {
				error: { status: 502 },
				request: { path: '/helm/v1/ships/42?nonce=private' },
			},
		});
		expect(
			JSON.stringify(vi.mocked(apiFetch).mock.calls[0][0].data)
		).not.toContain('private response body');
		await expect(
			middleware({ path: '/helm/v1/telemetry/errors' }, () =>
				Promise.reject(error)
			)
		).rejects.toBe(error);
		const controller = new AbortController();
		controller.abort();
		await expect(
			middleware(
				{ path: '/helm/v1/ships/42', signal: controller.signal },
				() => Promise.reject(error)
			)
		).rejects.toBe(error);
		expect(apiFetch).toHaveBeenCalledOnce();
	});

	it('silently drops reporting failures and limits unique errors', async () => {
		vi.mocked(apiFetch).mockRejectedValue(
			new Error('Reporting unavailable')
		);
		for (let i = 0; i < 25; i++) {
			log.error(`fault-${i}`, { error: new Error('fault') });
		}
		await Promise.resolve();
		expect(apiFetch).toHaveBeenCalledTimes(20);
	});

	it('captures uncaught errors and promise rejections without changing their browser handling', () => {
		window.dispatchEvent(
			new ErrorEvent('error', {
				error: new Error('Uncaught failure'),
				filename: 'https://site.test/app.js?nonce=private',
				lineno: 12,
			})
		);
		const event = new Event('unhandledrejection', { cancelable: true });
		Object.defineProperty(event, 'reason', {
			value: new Error('Promise failure'),
		});
		window.dispatchEvent(event);
		expect(apiFetch).toHaveBeenCalledTimes(2);
		expect(event.defaultPrevented).toBe(false);
		expect(vi.mocked(apiFetch).mock.calls[0][0].data).toMatchObject({
			details: { file: 'https://site.test/app.js?nonce=private' },
		});
	});

	it('keeps diagnostics bounded while leaving redaction to the server', () => {
		const value: Record<string, unknown> = {
			message: '\uD800'.repeat(15000),
			headers: { Authorization: 'secret' },
			apiKey: 'secret',
		};
		value.self = value;
		const serialized = serializeDiagnostic(value);
		expect(serialized).toMatchObject({
			headers: { Authorization: 'secret' },
			apiKey: 'secret',
			self: '[circular]',
		});
		log.error('large-error', value);
		const report = vi.mocked(apiFetch).mock.calls[0][0].data;
		expect(
			new TextEncoder().encode(JSON.stringify(report)).length
		).toBeLessThan(24576);
	});
});
