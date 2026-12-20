import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const mocks = vi.hoisted(() => ({
	fetch: vi.fn(),
	heartbeat: vi.fn(),
	dispatch: {
		setTransport: vi.fn(),
		receiveBroadcast: vi.fn(),
		receiveEventBatch: vi.fn(),
	},
	selectors: {
		getSubscribedChannels: () => ['private-ship.45'],
		getReplayRequest: () => ({ channels: { 'private-ship.45': 10 } }),
	},
	listeners: {} as Record<string, (event?: unknown) => void>,
	channel: { listen: vi.fn(), subscribed: vi.fn(), error: vi.fn() },
	connection: { state: 'connected', bind: vi.fn(), unbind: vi.fn() },
	options: {} as Record<string, unknown>,
	disconnect: vi.fn(),
	connect: vi.fn(),
}));
vi.mock('@wordpress/api-fetch', () => ({ default: mocks.fetch }));
vi.mock('@wordpress/data', () => ({
	dispatch: () => mocks.dispatch,
	select: () => mocks.selectors,
	subscribe: () => vi.fn(),
}));
vi.mock('@helm/core', () => ({
	log: { warn: vi.fn() },
	refreshGameClock: vi.fn(),
}));
vi.mock('./store', () => ({ store: {} }));
vi.mock('pusher-js', () => ({
	default: class {
		connection = mocks.connection;
		disconnect = mocks.disconnect;
		connect = mocks.connect;
		constructor(_key: string, options: Record<string, unknown>) {
			mocks.options = options;
		}
	},
}));
vi.mock('laravel-echo', () => ({
	default: class {
		private() {
			return mocks.channel;
		}
		disconnect = mocks.disconnect;
	},
}));
import { registerWebsocketTransport } from './websocket';

let dispose: (() => void) | undefined;
beforeEach(() => {
	vi.clearAllMocks();
	vi.useFakeTimers();
	vi.spyOn(document, 'hidden', 'get').mockReturnValue(false);
	vi.stubGlobal('wp', { heartbeat: { connectNow: mocks.heartbeat } });
	mocks.listeners = {};
	mocks.connection.state = 'connected';
	mocks.dispatch.receiveBroadcast.mockResolvedValue(undefined);
	mocks.dispatch.receiveEventBatch.mockResolvedValue(undefined);
	mocks.fetch.mockResolvedValue({
		channels: { 'private-ship.45': { cursor: 10, events: [] } },
	});
	mocks.channel.listen.mockImplementation((name, callback) => {
		mocks.listeners[name] = callback;
		return mocks.channel;
	});
	mocks.channel.subscribed.mockImplementation((callback) => {
		mocks.listeners.subscribed = callback;
		return mocks.channel;
	});
	mocks.channel.error.mockImplementation((callback) => {
		mocks.listeners.error = callback;
		return mocks.channel;
	});
	window.helm = {
		...window.helm,
		settings: {
			...window.helm?.settings,
			reverb: { key: 'public', host: 'relay.test', port: 443, tls: true },
		},
	};
});
afterEach(() => {
	dispose?.();
	dispose = undefined;
	expect(mocks.heartbeat).not.toHaveBeenCalled();
	vi.unstubAllGlobals();
	vi.restoreAllMocks();
	vi.useRealTimers();
});

async function settle() {
	await vi.advanceTimersByTimeAsync(0);
}
describe('websocket transport', () => {
	it('uses WordPress auth with Pusher parameter names and never sends a secret', async () => {
		dispose = registerWebsocketTransport();
		const auth = mocks.options.channelAuthorization as {
			customHandler: (params: unknown, callback: unknown) => void;
		};
		const callback = vi.fn();
		mocks.fetch.mockResolvedValueOnce({ auth: 'public:signature' });
		auth.customHandler(
			{ socketId: '123.456', channelName: 'private-ship.45' },
			callback
		);
		await settle();
		expect(mocks.fetch).toHaveBeenCalledWith({
			path: '/helm/v1/broadcast/auth',
			method: 'POST',
			data: { socket_id: '123.456', channel_name: 'private-ship.45' },
		});
		expect(callback).toHaveBeenCalledWith(null, {
			auth: 'public:signature',
		});
	});
	it('replays on subscription, then injects normal events without a fetch', async () => {
		dispose = registerWebsocketTransport();
		mocks.listeners.subscribed();
		await settle();
		expect(mocks.dispatch.setTransport).not.toHaveBeenCalled();
		mocks.fetch.mockClear();
		const event = { channel: 'private-ship.45', id: 11 };
		mocks.listeners['.helm.broadcast'](event);
		await settle();
		expect(mocks.dispatch.receiveBroadcast).toHaveBeenCalledWith(event);
		expect(mocks.fetch).not.toHaveBeenCalled();
	});
	it('fetches oversized hints and reconciles periodically even while connected', async () => {
		dispose = registerWebsocketTransport();
		mocks.listeners.subscribed();
		await settle();
		mocks.fetch.mockClear();
		mocks.listeners['.helm.broadcast.available']();
		await settle();
		expect(mocks.fetch).toHaveBeenCalledTimes(1);
		await vi.advanceTimersByTimeAsync(60_000);
		expect(mocks.fetch).toHaveBeenCalledTimes(2);
	});
	it('debounces focus and visibility changes until tab switching settles', async () => {
		dispose = registerWebsocketTransport();
		mocks.listeners.subscribed();
		await settle();
		mocks.fetch.mockClear();
		window.dispatchEvent(new Event('focus'));
		await vi.advanceTimersByTimeAsync(300);
		document.dispatchEvent(new Event('visibilitychange'));
		window.dispatchEvent(new Event('focus'));
		await vi.advanceTimersByTimeAsync(499);
		expect(mocks.fetch).not.toHaveBeenCalled();
		await vi.advanceTimersByTimeAsync(1);
		expect(mocks.fetch).toHaveBeenCalledTimes(1);
	});
	it('cancels pending catch-up when the tab is hidden again', async () => {
		dispose = registerWebsocketTransport();
		mocks.listeners.subscribed();
		await settle();
		mocks.fetch.mockClear();
		window.dispatchEvent(new Event('focus'));
		await vi.advanceTimersByTimeAsync(300);
		vi.spyOn(document, 'hidden', 'get').mockReturnValue(true);
		document.dispatchEvent(new Event('visibilitychange'));
		await vi.advanceTimersByTimeAsync(500);
		expect(mocks.fetch).not.toHaveBeenCalled();
	});
	it('catches up immediately on subscription and cancels a redundant resume', async () => {
		dispose = registerWebsocketTransport();
		window.dispatchEvent(new Event('focus'));
		mocks.listeners.subscribed();
		await settle();
		expect(mocks.fetch).toHaveBeenCalledTimes(1);
		await vi.advanceTimersByTimeAsync(500);
		expect(mocks.fetch).toHaveBeenCalledTimes(1);
	});
	it('cancels pending resume catch-up on disposal', async () => {
		dispose = registerWebsocketTransport();
		mocks.listeners.subscribed();
		await settle();
		mocks.fetch.mockClear();
		window.dispatchEvent(new Event('focus'));
		dispose?.();
		dispose = undefined;
		await vi.advanceTimersByTimeAsync(500);
		expect(mocks.fetch).not.toHaveBeenCalled();
	});
	it('applies each replay page before requesting more events', async () => {
		const firstPage = {
			channels: {
				'private-ship.45': { cursor: 11, events: [], has_more: true },
			},
		};
		const lastPage = {
			channels: { 'private-ship.45': { cursor: 12, events: [] } },
		};
		mocks.fetch
			.mockResolvedValueOnce(firstPage)
			.mockResolvedValueOnce(lastPage);
		dispose = registerWebsocketTransport();
		mocks.listeners.subscribed();
		await settle();
		expect(mocks.dispatch.receiveEventBatch.mock.calls).toEqual([
			[firstPage],
			[lastPage],
		]);
		expect(
			mocks.dispatch.receiveEventBatch.mock.invocationCallOrder[0]
		).toBeLessThan(mocks.fetch.mock.invocationCallOrder[1]);
	});
	it('coalesces catch-up hints received during an in-flight replay', async () => {
		let resolve!: (response: unknown) => void;
		mocks.fetch.mockImplementationOnce(
			() =>
				new Promise((done) => {
					resolve = done;
				})
		);
		dispose = registerWebsocketTransport();
		mocks.listeners.subscribed();
		mocks.listeners['.helm.broadcast.available']();
		mocks.listeners['.helm.broadcast.available']();
		expect(mocks.fetch).toHaveBeenCalledTimes(1);
		resolve({
			channels: { 'private-ship.45': { cursor: 11, events: [] } },
		});
		await settle();
		expect(mocks.fetch).toHaveBeenCalledTimes(2);
		expect(mocks.dispatch.receiveEventBatch).toHaveBeenCalledTimes(2);
	});
	it('stays on WebSockets through disconnect and catches up after resubscription', async () => {
		dispose = registerWebsocketTransport();
		mocks.listeners.subscribed();
		await settle();
		const onState = mocks.connection.bind.mock.calls[0][1];
		mocks.connection.state = 'disconnected';
		onState({ current: 'disconnected' });
		mocks.fetch.mockClear();
		await vi.advanceTimersByTimeAsync(60_000);
		expect(mocks.fetch).not.toHaveBeenCalled();
		expect(mocks.dispatch.setTransport).not.toHaveBeenCalled();
		mocks.connection.state = 'connected';
		mocks.listeners.subscribed();
		await settle();
		expect(mocks.dispatch.receiveEventBatch).toHaveBeenCalledTimes(2);
		expect(mocks.dispatch.setTransport).not.toHaveBeenCalled();
	});
	it('never enables Heartbeat when recovery fails, and skips missing configuration', async () => {
		dispose = registerWebsocketTransport();
		mocks.fetch.mockRejectedValueOnce(new Error('network unavailable'));
		mocks.listeners.subscribed();
		await settle();
		expect(mocks.dispatch.setTransport).not.toHaveBeenCalled();
		window.helm.settings.reverb = null;
		expect(registerWebsocketTransport()).toBeUndefined();
	});
	it('retries a denied subscription even when the socket remains connected', async () => {
		dispose = registerWebsocketTransport();
		mocks.listeners.error();
		expect(mocks.dispatch.setTransport).not.toHaveBeenCalled();
		await vi.advanceTimersByTimeAsync(60_000);
		expect(mocks.disconnect).toHaveBeenCalledTimes(1);
		expect(mocks.connect).toHaveBeenCalledTimes(1);
	});
	it('preserves the REST failure as the authorization error cause', async () => {
		dispose = registerWebsocketTransport();
		const failure = {
			code: 'rest_cookie_invalid_nonce',
			message: 'Expired nonce',
		};
		mocks.fetch.mockRejectedValueOnce(failure);
		const callback = vi.fn();
		const auth = mocks.options.channelAuthorization as {
			customHandler: (params: unknown, callback: unknown) => void;
		};
		auth.customHandler(
			{ socketId: '123.456', channelName: 'private-ship.45' },
			callback
		);
		await settle();
		expect(callback.mock.calls[0][0].cause).toBe(failure);
	});
	it('disconnects a previously authorized subscription when replay reports lost ownership', async () => {
		dispose = registerWebsocketTransport();
		mocks.fetch.mockResolvedValueOnce({
			channels: {
				'private-ship.45': {
					error: {
						code: 'helm.broadcast.channel_forbidden',
						data: { status: 403 },
					},
				},
			},
		});
		mocks.listeners.subscribed();
		await settle();
		expect(mocks.disconnect).toHaveBeenCalledTimes(1);
		mocks.listeners['.helm.broadcast']({
			channel: 'private-ship.45',
			id: 11,
		});
		expect(mocks.dispatch.receiveBroadcast).not.toHaveBeenCalled();
		expect(mocks.dispatch.setTransport).not.toHaveBeenCalled();
	});
	it.each([401, 403])(
		'disconnects when WordPress rejects recovery with HTTP %s',
		async (status) => {
			dispose = registerWebsocketTransport();
			mocks.fetch.mockRejectedValueOnce({
				code: 'rest_cookie_invalid_nonce',
				data: { status },
			});
			mocks.listeners.subscribed();
			await settle();
			expect(mocks.disconnect).toHaveBeenCalledTimes(1);
			mocks.listeners['.helm.broadcast']({
				channel: 'private-ship.45',
				id: 11,
			});
			expect(mocks.dispatch.receiveBroadcast).not.toHaveBeenCalled();
			expect(mocks.dispatch.setTransport).not.toHaveBeenCalled();
		}
	);
	it('aborts a stalled recovery and allows a later retry', async () => {
		dispose = registerWebsocketTransport();
		mocks.fetch.mockImplementationOnce(
			({ signal }: { signal: AbortSignal }) =>
				new Promise((_resolve, reject) => {
					signal.addEventListener('abort', () =>
						reject(new DOMException('Aborted', 'AbortError'))
					);
				})
		);
		mocks.listeners.subscribed();
		await vi.advanceTimersByTimeAsync(10_000);
		expect(mocks.dispatch.setTransport).not.toHaveBeenCalled();
		await vi.advanceTimersByTimeAsync(50_000);
		expect(mocks.dispatch.receiveEventBatch).toHaveBeenCalledTimes(1);
		expect(mocks.dispatch.setTransport).not.toHaveBeenCalled();
	});
	it('aborts in-flight recovery when the transport is disposed', async () => {
		dispose = registerWebsocketTransport();
		let requestSignal: AbortSignal | undefined;
		mocks.fetch.mockImplementationOnce(
			({ signal }: { signal: AbortSignal }) =>
				new Promise((_resolve, reject) => {
					requestSignal = signal;
					signal.addEventListener('abort', () =>
						reject(new DOMException('Aborted', 'AbortError'))
					);
				})
		);
		mocks.listeners.subscribed();
		dispose?.();
		dispose = undefined;
		await settle();
		expect(requestSignal?.aborted).toBe(true);
	});
	it('bounds recovery even when WordPress nonce refresh ignores the abort signal', async () => {
		dispose = registerWebsocketTransport();
		mocks.fetch.mockImplementationOnce(() => new Promise(() => {}));
		mocks.listeners.subscribed();
		await vi.advanceTimersByTimeAsync(10_000);
		expect(mocks.dispatch.setTransport).not.toHaveBeenCalled();
		await vi.advanceTimersByTimeAsync(50_000);
		expect(mocks.dispatch.receiveEventBatch).toHaveBeenCalledTimes(1);
		expect(mocks.dispatch.setTransport).not.toHaveBeenCalled();
	});
});
