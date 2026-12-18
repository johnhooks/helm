import { beforeEach, describe, expect, it, vi } from 'vitest';
import { registerLiveTransport } from './transport';

const mocks = vi.hoisted(() => ({
	heartbeat: vi.fn(),
	websocket: vi.fn(),
	dispose: vi.fn(),
	dispatch: { subscribeChannel: vi.fn(), setTransport: vi.fn() },
}));
vi.mock('@wordpress/data', () => ({ dispatch: () => mocks.dispatch }));
vi.mock('./store', () => ({ store: {} }));
vi.mock('./heartbeat', () => ({ registerHeartbeatTransport: mocks.heartbeat }));
vi.mock('./websocket', () => ({ registerWebsocketTransport: mocks.websocket }));

beforeEach(() => {
	vi.clearAllMocks();
	mocks.websocket.mockReturnValue(mocks.dispose);
	window.helm = {
		...window.helm,
		settings: {
			datacoreNamespace: 'test',
			debug: false,
			userId: 1,
			shipId: 45,
			liveCursors: { 'private-ship.45': 10 },
		},
	};
});

describe('live transport selection', () => {
	it('registers only Heartbeat when WebSocket configuration is absent', () => {
		registerLiveTransport();
		expect(mocks.heartbeat).toHaveBeenCalledOnce();
		expect(mocks.websocket).not.toHaveBeenCalled();
		expect(mocks.dispatch.setTransport).toHaveBeenCalledWith('heartbeat');
		expect(mocks.dispatch.subscribeChannel).toHaveBeenCalledWith(
			'private-ship.45',
			10
		);
	});

	it('registers only WebSockets when configured and returns its cleanup', () => {
		window.helm.settings.reverb = {
			key: 'public',
			host: 'relay.test',
			port: 443,
			tls: true,
		};
		expect(registerLiveTransport()).toBe(mocks.dispose);
		expect(mocks.websocket).toHaveBeenCalledOnce();
		expect(mocks.heartbeat).not.toHaveBeenCalled();
		expect(mocks.dispatch.setTransport).toHaveBeenCalledWith('websocket');
		expect(mocks.dispatch.subscribeChannel).toHaveBeenCalledWith(
			'private-ship.45',
			10
		);
	});

	it('does not start Heartbeat if WebSocket initialization fails', () => {
		window.helm.settings.reverb = {
			key: 'public',
			host: 'relay.test',
			port: 443,
			tls: true,
		};
		mocks.websocket.mockImplementationOnce(() => {
			throw new Error('Relay failed');
		});
		expect(registerLiveTransport).toThrow('Relay failed');
		expect(mocks.heartbeat).not.toHaveBeenCalled();
		expect(mocks.dispatch.setTransport).toHaveBeenCalledTimes(1);
		expect(mocks.dispatch.setTransport).toHaveBeenCalledWith('websocket');
	});
});
