import apiFetch from '@wordpress/api-fetch';
import { log, subscribeLogs } from '../../logger/src';

const ENDPOINT = '/helm/v1/telemetry/errors';
const WINDOW_MS = 60000;
let dispose: (() => void) | undefined;

/**
 * Preserve diagnostic fields of Error instances, without serializing arbitrary state.
 */
export function serializeDiagnostic(
	value: unknown,
	characters = 12000
): unknown {
	const seen = new WeakSet<object>();
	let budget = characters;
	let nodes = 150;
	const visit = (item: unknown, depth: number, key = ''): unknown => {
		if (--nodes < 0 || budget <= 0 || depth > 6) {
			return '[truncated]';
		}
		if (typeof item === 'string') {
			const text = item.slice(
				0,
				Math.min(budget, /stack/i.test(key) ? 6000 : 1500)
			);
			budget -= text.length;
			return text;
		}
		if (
			item === null ||
			typeof item === 'number' ||
			typeof item === 'boolean'
		) {
			return item;
		}
		if (typeof item !== 'object') {
			return String(item);
		}
		if (seen.has(item)) {
			return '[circular]';
		}
		seen.add(item);
		if (item instanceof Response) {
			return {
				status: item.status,
				statusText: item.statusText,
				url: item.url,
			};
		}
		if (Array.isArray(item)) {
			return item.slice(0, 10).map((child) => visit(child, depth + 1));
		}
		let entries: Array<[string, unknown]>;
		if (item instanceof Error) {
			entries = [
				['name', item.name],
				['message', item.message],
				['stack', item.stack],
				['cause', item.cause],
			];
			for (const property of ['detail', 'data', 'causes', 'isSafe']) {
				if (property in item) {
					entries.push([
						property,
						(item as unknown as Record<string, unknown>)[property],
					]);
				}
			}
		} else {
			try {
				entries = Object.entries(item).slice(0, 20);
			} catch {
				return '[unreadable]';
			}
		}
		const result: Record<string, unknown> = Object.create(null);
		for (const [property, child] of entries) {
			if (budget <= 0) {
				break;
			}
			const name = property.slice(0, 120);
			budget -= name.length;
			result[name] = visit(child, depth + 1, name);
		}
		return result;
	};
	return visit(value, 0);
}

async function sendReport(payload: Record<string, unknown>): Promise<void> {
	// The logger already prints errors when debugging is enabled.
	const alreadyLogged = window.helm?.settings?.debug;
	let status: number | undefined;
	try {
		// A raw 403 prevents apiFetch from refreshing a nonce and replaying
		// a diagnostic report after the session changes.
		const response = await apiFetch({
			path: ENDPOINT,
			method: 'POST',
			data: payload,
			parse: false,
		});
		if (response.status === 202) {
			return;
		}
		status = response.status;
	} catch (error) {
		if (error instanceof Response) {
			status = error.status;
		}
	}

	if (!alreadyLogged) {
		// Bypass the logger so a failed delivery cannot generate another report.
		const reason = status ? ` (HTTP ${status})` : '';
		// eslint-disable-next-line no-console
		console.error(`[helm] Unsent telemetry${reason}`, payload);
	}
}

/**
 * Opt in from the production core entry, not Storybook or package imports.
 */
export function initializeTelemetry(): () => void {
	if (dispose) {
		return dispose;
	}
	let enabled = true;
	let windowStarted = Date.now();
	let count = 0;
	const recent = new Map<string, number>();
	const unsubscribe = subscribeLogs((entry) => {
		if (entry.level !== 'error') {
			return;
		}
		const now = Date.now();
		if (now - windowStarted >= WINDOW_MS) {
			windowStarted = now;
			count = 0;
			recent.clear();
		}
		const diagnostic = serializeDiagnostic(entry.data);
		const details =
			typeof diagnostic === 'object' &&
			diagnostic !== null &&
			!Array.isArray(diagnostic)
				? diagnostic
				: { value: diagnostic };
		const key = entry.message + JSON.stringify(details);
		if (count >= 20 || recent.has(key)) {
			return;
		}
		recent.set(key, now);
		count++;
		const shipId = window.helm?.settings?.shipId;
		const url = new URL(window.location.href);
		const script = document.getElementById(
			'helm-core-js'
		) as HTMLScriptElement | null;
		const build = script
			? new URL(script.src, window.location.href).searchParams
					.get('ver')
					?.slice(0, 80)
			: undefined;
		const payload = {
			event: entry.message.slice(0, 160),
			client_time: entry.time,
			location: url.pathname.slice(0, 1000),
			screen: (url.searchParams.get('page') ?? '').slice(0, 160),
			browser: navigator.userAgent.slice(0, 512),
			details,
			...(build ? { build } : {}),
			...(typeof shipId === 'number' && shipId > 0
				? { ship_id: shipId }
				: {}),
		};
		if (new TextEncoder().encode(JSON.stringify(payload)).length > 24000) {
			payload.details = {
				truncated: true,
				value: serializeDiagnostic(entry.data, 2000),
			};
		}
		void sendReport(payload);
	});
	apiFetch.use(async (options, next) => {
		try {
			return await next(options);
		} catch (error) {
			const path = options.path ?? options.url ?? '';
			const telemetryRequest = path.includes('/telemetry/errors');
			const aborted =
				options.signal?.aborted ||
				(error instanceof Error && error.name === 'AbortError');
			if (enabled && !telemetryRequest && !aborted) {
				log.error('client.request_failed', {
					request: {
						method: options.method ?? 'GET',
						path,
					},
					error,
				});
			}
			throw error;
		}
	});
	const onError = (event: ErrorEvent) =>
		log.error('client.uncaught_error', {
			error: event.error ?? event.message,
			file: event.filename,
			line: event.lineno,
			column: event.colno,
		});
	const onRejection = (event: PromiseRejectionEvent) =>
		log.error('client.unhandled_rejection', { error: event.reason });
	window.addEventListener('error', onError);
	window.addEventListener('unhandledrejection', onRejection);
	dispose = () => {
		enabled = false;
		unsubscribe();
		window.removeEventListener('error', onError);
		window.removeEventListener('unhandledrejection', onRejection);
		dispose = undefined;
	};
	return dispose;
}
