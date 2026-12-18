import { __ } from '@wordpress/i18n';
import { META_SCHEMA, createMetaRepository } from './meta';
import { NODES_SCHEMA, createNodesRepository } from './nodes';
import { STARS_SCHEMA, createStarsRepository } from './stars';
import { USER_EDGES_SCHEMA, createUserEdgesRepository } from './user-edges';
import { ErrorCode, HelmError } from '@helm/errors';
import type {
	Connection,
	Datacore,
	DatacoreOptions,
	SQLiteParam,
	SQLiteValue,
	WorkerRequest,
	WorkerResponse,
} from './types';

type PendingRequest = {
	operation: WorkerRequest['type'];
	resolve: (value: WorkerResponse) => void;
	reject: (reason: Error) => void;
};

let counter = 0;
function nextId(): string {
	return `dc_${++counter}`;
}

/**
 * Create a Datacore instance backed by a web worker.
 *
 * The worker boots SQLite with OPFS persistence, then accepts
 * query, run, exec, and close messages over postMessage.
 *
 * @param  options
 * @throws {HelmError} with code `helm.datacore.unsupported` if the browser lacks required APIs.
 */
export async function createDatacore(
	options: DatacoreOptions
): Promise<Datacore> {
	if (typeof Worker === 'undefined') {
		throw HelmError.safe(
			ErrorCode.DatacoreUnsupported,
			__(
				'Datacore requires Web Workers, which is not available in this browser.',
				'helm'
			)
		);
	}
	if (!navigator.storage?.getDirectory) {
		throw HelmError.safe(
			ErrorCode.DatacoreUnsupported,
			__(
				'Datacore requires Origin Private File System, which is not available in this browser.',
				'helm'
			)
		);
	}

	const pending = new Map<string, PendingRequest>();

	const workerUrl =
		options.workerUrl ?? new URL('./worker.ts', import.meta.url);
	const isModule =
		String(workerUrl).endsWith('.ts') || String(workerUrl).endsWith('.mjs');
	// A script load failure can arrive as a bare Event with no filename.
	const workerFile = String(workerUrl).split(/[?#]/, 1)[0];
	let worker: Worker;
	try {
		worker = new Worker(
			workerUrl,
			isModule ? { type: 'module' } : undefined
		);
	} catch (cause) {
		throw new HelmError(
			ErrorCode.DatacoreWorkerError,
			'Could not start the DataCore worker.',
			{
				cause,
				data: { operation: 'start', file: workerFile },
			}
		);
	}

	worker.onmessage = (event: MessageEvent<WorkerResponse>) => {
		const msg = event.data;

		const req = pending.get(msg.id);
		if (!req) {
			return;
		}
		pending.delete(msg.id);

		if (msg.type === 'error') {
			req.reject(
				new HelmError(
					ErrorCode.DatacoreWorkerError,
					msg.payload.message,
					{
						cause: msg.payload,
						data: { operation: req.operation, file: workerFile },
					}
				)
			);
		} else {
			req.resolve(msg);
		}
	};

	function rejectPending(detail: string, event?: ErrorEvent) {
		for (const req of pending.values()) {
			req.reject(
				new HelmError(ErrorCode.DatacoreWorkerError, detail, {
					cause: event?.error ?? null,
					data: {
						operation: req.operation,
						file:
							event?.filename?.split(/[?#]/, 1)[0] || workerFile,
						line: event?.lineno ?? null,
						column: event?.colno ?? null,
					},
				})
			);
		}
		pending.clear();
	}

	worker.onerror = (event) => {
		rejectPending(
			event.message ||
				'DataCore worker failed without a browser error message.',
			event
		);
	};
	worker.onmessageerror = () => {
		rejectPending('Could not deserialize the DataCore worker response.');
	};

	function send(message: WorkerRequest): Promise<WorkerResponse> {
		return new Promise<WorkerResponse>((resolve, reject) => {
			pending.set(message.id, {
				operation: message.type,
				resolve,
				reject,
			});
			worker.postMessage(message);
		});
	}

	async function sendQuery<Row>(
		sql: string,
		params?: SQLiteParam[]
	): Promise<Row[]> {
		const response = await send({
			id: nextId(),
			type: 'query',
			payload: { sql, params },
		});

		if (response.type !== 'result') {
			throw new HelmError(ErrorCode.DatacoreUnexpectedResponse);
		}

		return response.payload.rows.map((row) => {
			const obj: Record<string, SQLiteValue> = {};
			for (let i = 0; i < response.payload.columns.length; i++) {
				obj[response.payload.columns[i]] = row[i];
			}
			return obj as Row;
		});
	}

	async function sendRun(sql: string, params?: SQLiteParam[]): Promise<void> {
		const response = await send({
			id: nextId(),
			type: 'run',
			payload: { sql, params },
		});

		if (response.type !== 'result') {
			throw new HelmError(ErrorCode.DatacoreUnexpectedResponse);
		}
	}

	async function sendExec(sql: string): Promise<void> {
		const response = await send({
			id: nextId(),
			type: 'exec',
			payload: { sql },
		});

		if (response.type !== 'result') {
			throw new HelmError(ErrorCode.DatacoreUnexpectedResponse);
		}
	}

	let savepointId = 0;

	async function sendTransaction<T>(fn: () => Promise<T>): Promise<T> {
		const name = `sp_${++savepointId}`;
		await sendExec(`SAVEPOINT ${name}`);
		try {
			const result = await fn();
			await sendExec(`RELEASE ${name}`);
			return result;
		} catch (e) {
			await sendExec(`ROLLBACK TO ${name}`);
			await sendExec(`RELEASE ${name}`);
			throw e;
		}
	}

	let storage: Datacore['storage'];
	try {
		// Boot the worker, then initialize the cache schema.
		const ready = await send({ id: nextId(), type: 'init' });
		if (ready.type !== 'ready') {
			throw new HelmError(ErrorCode.DatacoreUnexpectedResponse);
		}
		storage = ready.storage;
		await sendExec(NODES_SCHEMA);
		await sendExec(USER_EDGES_SCHEMA);
		await sendExec(STARS_SCHEMA);
		await sendExec(META_SCHEMA);
	} catch (error) {
		// Failed startup must not leave a worker holding storage locks.
		worker.terminate();
		throw error;
	}

	const conn: Connection = {
		query: sendQuery,
		run: sendRun,
		exec: sendExec,
		transaction: sendTransaction,
	};

	return {
		storage,
		...createStarsRepository(conn),
		...createNodesRepository(conn),
		...createUserEdgesRepository(conn, options.userId),
		...createMetaRepository(conn, options.userId),
		transaction: sendTransaction,

		// Only a different Origin invalidates every pilot's local graph.
		async resetNavigation(): Promise<void> {
			await sendExec(`DELETE FROM user_edges;
				DELETE FROM stars;
				DELETE FROM nodes;
				DELETE FROM _meta;`);
		},

		async close(): Promise<void> {
			try {
				await send({ id: nextId(), type: 'close' });
			} finally {
				worker.terminate();
			}
		},
	};
}
