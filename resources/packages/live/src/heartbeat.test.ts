import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { registerHeartbeatTransport } from './heartbeat';

const mocks = vi.hoisted(() => ({
	on: vi.fn(),
	receiveEventBatch: vi.fn(),
	getReplayRequest: vi.fn(),
}));
vi.mock('@wordpress/data', () => ({
	dispatch: () => ({ receiveEventBatch: mocks.receiveEventBatch }),
	select: () => ({ getReplayRequest: mocks.getReplayRequest }),
}));
vi.mock('./store', () => ({ store: {} }));
vi.mock('@helm/core', () => ({ log: { debug: vi.fn() } }));

beforeEach(() => {
	vi.clearAllMocks();
	vi.stubGlobal('jQuery', () => ({ on: mocks.on }));
	vi.spyOn(document, 'addEventListener').mockImplementation(() => {});
	vi.spyOn(window, 'addEventListener').mockImplementation(() => {});
	window.helm = {
		...window.helm,
		settings: { ...window.helm?.settings, reverb: null },
	};
});
afterEach(() => {
	vi.restoreAllMocks();
	vi.unstubAllGlobals();
});

describe('Heartbeat transport', () => {
	it('does not register any Helm Heartbeat hooks when WebSockets are configured', () => {
		window.helm.settings.reverb = {
			key: 'public',
			host: 'relay.test',
			port: 443,
			tls: true,
		};
		registerHeartbeatTransport();
		expect(mocks.on).not.toHaveBeenCalled();
		expect(window.addEventListener).not.toHaveBeenCalled();
		expect(document.addEventListener).not.toHaveBeenCalled();
	});

	it('sends cursors and applies event batches without WebSocket configuration', () => {
		const request = { channels: { 'private-ship.45': 10 } };
		mocks.getReplayRequest.mockReturnValue(request);
		registerHeartbeatTransport();
		const handlers = Object.fromEntries(mocks.on.mock.calls);
		const data: Record<string, unknown> = {};
		handlers['heartbeat-send'](null, data);
		expect(data.helm_broadcast).toEqual(request);
		const response = {
			channels: { 'private-ship.45': { cursor: 11, events: [] } },
		};
		handlers['heartbeat-tick'](null, { helm_broadcast: response });
		expect(mocks.receiveEventBatch).toHaveBeenCalledWith(response);
	});
});
