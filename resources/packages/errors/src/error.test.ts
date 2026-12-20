import { describe, it, expect } from 'vitest';
import { ErrorCode } from './error-code';
import { ServerErrorCode } from './server-error-code';
import { HelmError } from './helm-error';
import { formatError } from './format-error';
import { isWpRestErrorResponse } from './utils';

describe('ErrorCode', () => {
	it('has client-side datacore codes', () => {
		expect(ErrorCode.DatacoreUnsupported).toBe('helm.datacore.unsupported');
		expect(ErrorCode.DatacoreOpenFailed).toBe('helm.datacore.open_failed');
	});

	it('has client-side cache codes', () => {
		expect(ErrorCode.CacheFetchFailed).toBe('helm.cache.fetch_failed');
		expect(ErrorCode.CacheSyncFailed).toBe('helm.cache.sync_failed');
	});

	it('has an Unknown fallback', () => {
		expect(ErrorCode.Unknown).toBe('helm.unknown_error');
	});

	it('works as HelmError code', () => {
		const err = new HelmError(
			ErrorCode.DatacoreUnsupported,
			'Not supported'
		);
		expect(err.message).toBe('helm.datacore.unsupported');
	});
});

describe('ServerErrorCode', () => {
	it('mirrors PHP error codes with helm. prefix', () => {
		expect(ServerErrorCode.ShipNotFound).toBe('helm.ship.not_found');
		expect(ServerErrorCode.ActionFailed).toBe('helm.action.failed');
		expect(ServerErrorCode.NavigationNoRoute).toBe(
			'helm.navigation.no_route'
		);
	});

	it('matches a power rejection independently of translated detail', () => {
		const error = HelmError.from({
			code: 'helm.ship.insufficient_power',
			message: 'Charge insuffisante',
			data: { status: 422 },
		});
		expect(error.message).toBe(ServerErrorCode.ShipInsufficientPower);
	});

	it('preserves WordPress errors outside the server enum', () => {
		const error = HelmError.from({
			code: 'rest_invalid_param',
			message: 'Invalid parameter.',
			data: { status: 400 },
		});
		expect(error.message).toBe('rest_invalid_param');
		expect(error.status).toBe(400);
		expect(formatError(error).detail).toBe('Invalid parameter.');
	});
});

describe('HelmError', () => {
	it('puts code in .message and human text in .detail', () => {
		const err = new HelmError('helm.ship.not_found', 'Ship not found');

		expect(err.message).toBe('helm.ship.not_found');
		expect(err.detail).toBe('Ship not found');
	});

	it('preserves data bag', () => {
		const err = new HelmError('helm.validation', 'Invalid', {
			data: { status: 400, params: { name: 'Required' } },
		});

		expect(err.data).toEqual({ status: 400, params: { name: 'Required' } });
	});

	it('detail defaults to empty string when omitted', () => {
		const err = new HelmError('helm.datacore.open_failed');

		expect(err.message).toBe('helm.datacore.open_failed');
		expect(err.detail).toBe('');
	});

	it('defaults data to empty object and causes to empty array', () => {
		const err = new HelmError('code', 'msg');

		expect(err.data).toEqual({});
		expect(err.causes).toEqual([]);
	});

	it('defaults isSafe to false', () => {
		const err = new HelmError('code', 'msg');

		expect(err.isSafe).toBe(false);
	});

	it('accepts isSafe override', () => {
		const err = new HelmError('code', 'msg', { isSafe: true });

		expect(err.isSafe).toBe(true);
	});

	it('status getter extracts data.status', () => {
		const err = new HelmError('code', 'msg', {
			data: { status: 404 },
		});

		expect(err.status).toBe(404);
	});

	it('status getter returns undefined when no status', () => {
		const err = new HelmError('code', 'msg');

		expect(err.status).toBeUndefined();
	});

	it('name property is HelmError', () => {
		const err = new HelmError('code', 'msg');

		expect(err.name).toBe('HelmError');
	});

	it('is an instance of Error', () => {
		const err = new HelmError('code', 'msg');

		expect(err).toBeInstanceOf(Error);
	});
});

describe('HelmError.from()', () => {
	it('keeps coded exceptions private through normalization and wrapping', async () => {
		const native = Object.assign(new Error('disk diagnostic'), {
			code: 'EIO',
		});
		expect(isWpRestErrorResponse(native)).toBe(false);
		for (const error of [
			HelmError.from(native),
			await HelmError.asyncFrom(native),
		]) {
			expect(error.isSafe).toBe(false);
			expect(error.cause).toBe(native);
			expect(formatError(error).detail).not.toContain(native.message);
			expect(
				formatError(HelmError.safe('failed', 'Order failed', error))
			).toEqual({ detail: 'Order failed', causes: [] });
		}
	});

	it.each([
		{ additional_errors: {} },
		{ additional_errors: [null] },
		{ additional_errors: [{ code: 'bad', message: {} }] },
	])('ignores malformed causes in $additional_errors', async (input) => {
		const body = { code: 'rejected', message: 'Order rejected', ...input };
		expect(isWpRestErrorResponse(body)).toBe(false);
		const raw = await HelmError.asyncFrom(
			Response.json(body, { status: 422 })
		);
		expect(raw.status).toBe(422);
		for (const error of [HelmError.from(body), raw]) {
			expect(formatError(error)).toEqual({
				detail: body.message,
				causes: [],
			});
		}
	});

	it('preserves valid causes alongside malformed entries', () => {
		const error = HelmError.from({
			code: 'failed',
			message: 'Order failed',
			data: null,
			additional_errors: [
				null,
				Object.assign(new Error('diagnostic'), { code: 'EIO' }),
				{ code: 'power', message: 'Recharge', data: { status: 422 } },
			],
		});
		expect(formatError(error).causes).toEqual(['Recharge']);
		expect(error.causes[0].status).toBe(422);
	});

	it('returns HelmError as-is', () => {
		const original = new HelmError('helm.test', 'test');
		const result = HelmError.from(original);

		expect(result).toBe(original);
	});

	it('converts WP REST error response', () => {
		const wpError = {
			code: 'helm.action.failed',
			message: 'Action failed',
			data: { status: 422 },
		};

		const err = HelmError.from(wpError);

		expect(err.message).toBe('helm.action.failed');
		expect(err.detail).toBe('Action failed');
		expect(err.status).toBe(422);
		expect(err.isSafe).toBe(true);
		expect(err.causes).toEqual([]);
	});

	it('preserves full data bag from WP REST error', () => {
		const wpError = {
			code: 'helm.validation',
			message: 'Validation failed',
			data: {
				status: 400,
				params: { name: 'Required' },
				details: { field: 'name' },
			},
		};

		const err = HelmError.from(wpError);

		expect(err.data).toEqual({
			status: 400,
			params: { name: 'Required' },
			details: { field: 'name' },
		});
	});

	it('converts additional_errors to nested causes', () => {
		const wpError = {
			code: 'helm.action.failed',
			message: 'Jump failed',
			data: { status: 422 },
			additional_errors: [
				{
					code: 'helm.navigation.no_route',
					message: 'No known route to target',
					data: { status: 422 },
				},
			],
		};

		const err = HelmError.from(wpError);

		expect(err.causes).toHaveLength(1);
		expect(err.causes[0].message).toBe('helm.navigation.no_route');
		expect(err.causes[0].detail).toBe('No known route to target');
		expect(err.causes[0].data).toEqual({ status: 422 });
	});

	it('wraps plain Error as unknown code and marks unsafe', () => {
		const err = HelmError.from(new Error('Something broke'));

		expect(err.message).toBe('helm.unknown_error');
		expect(err.detail).toBe('Something broke');
		expect(err.isSafe).toBe(false);
	});

	it('wraps string as unknown code and marks unsafe', () => {
		const err = HelmError.from('Network timeout');

		expect(err.message).toBe('helm.unknown_error');
		expect(err.detail).toBe('Network timeout');
		expect(err.isSafe).toBe(false);
	});

	it('preserves the original error and both stacks through the cause chain', () => {
		const root = new Error('Original cause');
		const original = new TypeError('Private failure', { cause: root });
		original.stack = 'TypeError: original failure location';
		const wrapped = HelmError.from(original);

		expect(wrapped.cause).toBe(original);
		expect(original.cause).toBe(root);
		expect(original.stack).toBe('TypeError: original failure location');
		expect(wrapped.stack).toContain('HelmError: helm.unknown_error');
		expect(wrapped.stack).not.toBe(original.stack);
	});

	it('wraps unexpected values as unknown code and marks unsafe', () => {
		const err = HelmError.from(42);

		expect(err.message).toBe('helm.unknown_error');
		expect(err.detail).toBe('An unknown error occurred');
		expect(err.isSafe).toBe(false);
	});

	it('handles WP REST error with no data', () => {
		const wpError = {
			code: 'rest_forbidden',
			message: 'Sorry, you are not allowed to do that.',
		};

		const err = HelmError.from(wpError);

		expect(err.message).toBe('rest_forbidden');
		expect(err.detail).toBe('Sorry, you are not allowed to do that.');
		expect(err.data).toEqual({});
		expect(err.status).toBeUndefined();
	});
});

describe('HelmError.asyncFrom()', () => {
	it('delegates non-Response values to from()', async () => {
		const wpError = {
			code: 'helm.ship.not_found',
			message: 'Ship not found',
			data: { status: 404 },
		};

		const err = await HelmError.asyncFrom(wpError);

		expect(err.message).toBe('helm.ship.not_found');
		expect(err.isSafe).toBe(true);
	});

	it('parses Response body as WP REST error', async () => {
		const body = {
			code: 'helm.action.failed',
			message: 'Action failed',
			data: { status: 422 },
		};
		const response = new Response(JSON.stringify(body), { status: 422 });

		const err = await HelmError.asyncFrom(response);

		expect(err.message).toBe('helm.action.failed');
		expect(err.detail).toBe('Action failed');
		expect(err.isSafe).toBe(true);
		expect(err.status).toBe(422);
	});

	it('returns unsafe error for Response with non-WP-REST JSON', async () => {
		const response = new Response(JSON.stringify({ error: 'nope' }), {
			status: 500,
			statusText: 'Internal Server Error',
		});

		const err = await HelmError.asyncFrom(response);

		expect(err.message).toBe('helm.unknown_error');
		expect(err.isSafe).toBe(false);
		expect(err.detail).toBe('HTTP 500 Internal Server Error');
	});

	it('returns unsafe error for Response with invalid JSON', async () => {
		const response = new Response('<html>Server Error</html>', {
			status: 500,
			statusText: 'Internal Server Error',
		});

		const err = await HelmError.asyncFrom(response);

		expect(err.message).toBe('helm.unknown_error');
		expect(err.isSafe).toBe(false);
		expect(err.detail).toBe('HTTP 500 Internal Server Error');
	});

	it('passes through HelmError instances', async () => {
		const original = new HelmError('helm.test', 'test');
		const result = await HelmError.asyncFrom(original);

		expect(result).toBe(original);
	});

	it('wraps plain Error as unknown', async () => {
		const err = await HelmError.asyncFrom(new Error('Network failure'));

		expect(err.message).toBe('helm.unknown_error');
		expect(err.detail).toBe('Network failure');
		expect(err.isSafe).toBe(false);
	});
});

describe('HelmError.safe()', () => {
	it('creates a safe error with isSafe true', () => {
		const err = HelmError.safe(
			'helm.datacore.open_failed',
			'A database error occurred.'
		);

		expect(err.message).toBe('helm.datacore.open_failed');
		expect(err.detail).toBe('A database error occurred.');
		expect(err.isSafe).toBe(true);
		expect(err.causes).toEqual([]);
		expect(err.cause).toBeUndefined();
	});

	it('stores the original error in native Error.cause', () => {
		const original = new Error('IndexedDB access denied');
		const err = HelmError.safe(
			'helm.datacore.open_failed',
			'A database error occurred.',
			original
		);

		expect(err.isSafe).toBe(true);
		expect(err.cause).toBe(original);
		expect(err.causes).toEqual([]);
	});

	it('stores a HelmError cause in native Error.cause', () => {
		const original = new HelmError('helm.inner', 'Inner error');
		const err = HelmError.safe('helm.outer', 'Outer error', original);

		expect(err.cause).toBe(original);
		expect(err.causes).toEqual([]);
	});
});

describe('HelmError.is()', () => {
	it('returns true for HelmError instances', () => {
		expect(HelmError.is(new HelmError('code', 'msg'))).toBe(true);
	});

	it('returns false for plain Error', () => {
		expect(HelmError.is(new Error('msg'))).toBe(false);
	});

	it('returns false for non-errors', () => {
		expect(HelmError.is('string')).toBe(false);
		expect(HelmError.is(null)).toBe(false);
		expect(HelmError.is(undefined)).toBe(false);
	});
});

describe('isWpRestErrorResponse()', () => {
	it('returns true for valid WP REST error shape', () => {
		expect(isWpRestErrorResponse({ code: 'test', message: 'msg' })).toBe(
			true
		);
	});

	it('returns true with data and additional_errors', () => {
		expect(
			isWpRestErrorResponse({
				code: 'test',
				message: 'msg',
				data: { status: 400 },
				additional_errors: [],
			})
		).toBe(true);
	});

	it('returns false for non-objects', () => {
		expect(isWpRestErrorResponse('string')).toBe(false);
		expect(isWpRestErrorResponse(null)).toBe(false);
		expect(isWpRestErrorResponse(42)).toBe(false);
	});

	it('returns false when code or message is missing', () => {
		expect(isWpRestErrorResponse({ code: 'test' })).toBe(false);
		expect(isWpRestErrorResponse({ message: 'msg' })).toBe(false);
	});

	it('returns false when code or message is not a string', () => {
		expect(isWpRestErrorResponse({ code: 123, message: 'msg' })).toBe(
			false
		);
		expect(isWpRestErrorResponse({ code: 'test', message: 123 })).toBe(
			false
		);
	});
});

describe('formatError()', () => {
	it('returns safe detail for a safe HelmError', () => {
		const err = HelmError.safe('helm.test', 'Something went wrong.');
		const result = formatError(err);

		expect(result.detail).toBe('Something went wrong.');
		expect(result.causes).toEqual([]);
	});

	it('returns fallback detail for an unsafe error', () => {
		const err = new HelmError('helm.unknown_error', 'stack trace garbage');
		const result = formatError(err);

		expect(result.detail).toBe('Bridge could not retrieve failure details');
		expect(result.causes).toEqual([]);
	});

	it('collects horizontal causes (additional_errors)', () => {
		const err = new HelmError('helm.action.failed', 'Action failed', {
			isSafe: true,
			causes: [
				new HelmError('helm.navigation.no_route', 'No known route', {
					isSafe: true,
				}),
				new HelmError('helm.fuel.empty', 'Not enough fuel', {
					isSafe: true,
				}),
			],
		});

		const result = formatError(err);

		expect(result.detail).toBe('Action failed');
		expect(result.causes).toEqual(['No known route', 'Not enough fuel']);
	});

	it('collects vertical cause chain via Error.cause', () => {
		const inner = HelmError.safe('helm.server', 'Server error');
		const outer = HelmError.safe(
			'helm.store',
			'Could not load data.',
			inner
		);

		const result = formatError(outer);

		expect(result.detail).toBe('Could not load data.');
		expect(result.causes).toEqual(['Server error']);
	});

	it('walks both dimensions: vertical chain with horizontal siblings', () => {
		const inner = new HelmError('helm.action.failed', 'Jump failed', {
			isSafe: true,
			causes: [
				new HelmError('helm.navigation.no_route', 'No route', {
					isSafe: true,
				}),
			],
		});
		const outer = HelmError.safe(
			'helm.store',
			'Could not perform action.',
			inner
		);

		const result = formatError(outer);

		expect(result.detail).toBe('Could not perform action.');
		expect(result.causes).toEqual(['Jump failed', 'No route']);
	});

	it('skips unsafe messages in the cause chain', () => {
		const inner = new HelmError('helm.unknown_error', 'raw stack trace');
		const outer = HelmError.safe('helm.store', 'Safe message.', inner);

		const result = formatError(outer);

		expect(result.detail).toBe('Safe message.');
		expect(result.causes).toEqual([]);
	});

	it('handles non-HelmError input', () => {
		const result = formatError(new Error('whoops'));

		expect(result.detail).toBe('Bridge could not retrieve failure details');
		expect(result.causes).toEqual([]);
	});

	it('traverses native errors to safe causes without displaying technical details', () => {
		const inner = HelmError.safe('helm.server', 'Server unavailable.');
		const native = new TypeError('Private failure', { cause: inner });
		const outer = HelmError.safe(
			'helm.store',
			'Could not load data.',
			native
		);

		expect(formatError(outer)).toEqual({
			detail: 'Could not load data.',
			causes: ['Server unavailable.'],
		});
	});
});
