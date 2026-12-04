import type { SystemExploration } from '@helm/actions';

type FetchRecords = (
	shipId: number,
	nodeId: number,
	signal?: AbortSignal
) => Promise<SystemExploration>;
type Request = {
	controller: AbortController;
	promise: Promise<SystemExploration>;
	users: number;
};
const pending = new WeakMap<FetchRecords, Map<string, Request>>();

/**
 * Share simultaneous reads; abort only after the last consumer releases its request.
 */
export function acquireSystemRecords(
	fetchRecords: FetchRecords,
	shipId: number,
	nodeId: number,
	revision: string
) {
	let requests = pending.get(fetchRecords);
	if (!requests) {
		requests = new Map();
		pending.set(fetchRecords, requests);
	}
	const key = JSON.stringify([shipId, nodeId, revision]);
	let request = requests.get(key);
	if (!request) {
		const controller = new AbortController();
		request = {
			controller,
			promise: fetchRecords(shipId, nodeId, controller.signal),
			users: 0,
		};
		requests.set(key, request);
		const cleanup = () => {
			if (requests.get(key) === request) {
				requests.delete(key);
			}
		};
		void request.promise.then(cleanup, cleanup);
	}
	request.users++;
	const current = request;
	return {
		promise: current.promise,
		release() {
			current.users--;
			if (current.users === 0) {
				current.controller.abort();
				if (requests.get(key) === current) {
					requests.delete(key);
				}
			}
		},
	};
}
