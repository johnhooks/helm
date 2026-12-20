import { ErrorCode } from './error-code';
import type { HelmErrorOptions } from './types';
import { isWpRestErrorEntry } from './utils';

/**
 * Structured error for the Helm plugin.
 *
 * - `message` (inherited from Error) holds the error **code** (e.g. "helm.ship.not_found")
 *   for stack traces and programmatic matching.
 * - `detail` holds the human-readable, translatable message for display.
 * - `isSafe` indicates whether `detail` is a translatable, user-facing string
 *   safe to render in the UI. Errors from `from()` wrapping unknown throws are
 *   marked unsafe since they may contain technical messages.
 * - `data` preserves the full WP_Error data bag (status, params, etc.).
 * - `causes` holds nested errors from WP_Error's `additional_errors`.
 */
export class HelmError extends Error {
	override readonly message: string;
	readonly detail: string;
	readonly isSafe: boolean;
	readonly data: Record<string, unknown>;
	readonly causes: readonly HelmError[];

	constructor(code: string, detail?: string, options?: HelmErrorOptions) {
		super(code, { cause: options?.cause });
		this.name = 'HelmError';
		this.message = code;
		this.detail = detail ?? '';
		this.isSafe = options?.isSafe ?? false;
		this.data = options?.data ?? {};
		this.causes = options?.causes ?? [];
	}

	/**
	 * HTTP status extracted from data.status, if present.
	 */
	get status(): number | undefined {
		const s = this.data.status;
		return typeof s === 'number' ? s : undefined;
	}

	/**
	 * Convert an unknown thrown value to a HelmError.
	 */
	static from(error: unknown): HelmError {
		if (HelmError.is(error)) {
			return error;
		}

		if (isWpRestErrorEntry(error)) {
			const entries =
				'additional_errors' in error &&
				Array.isArray(error.additional_errors)
					? error.additional_errors.filter(isWpRestErrorEntry)
					: [];
			return new HelmError(error.code, error.message, {
				isSafe: true,
				data: error.data ?? {},
				causes: entries.map(
					(e) =>
						new HelmError(e.code, e.message, {
							isSafe: true,
							data: e.data ?? {},
						})
				),
			});
		}

		let detail: string;
		if (error instanceof Error) {
			detail = error.message;
		} else if (typeof error === 'string') {
			detail = error;
		} else {
			detail = 'An unknown error occurred';
		}

		return new HelmError(ErrorCode.Unknown, detail, {
			isSafe: false,
			cause: error,
		});
	}

	/**
	 * Convert an unknown thrown value to a HelmError, awaiting Response bodies.
	 *
	 * Use this in catch blocks where apiFetch may throw a raw Response
	 * (e.g. when the response isn't valid JSON, or with `parse: false`).
	 * The Response body is parsed as JSON and inspected for a WP REST error.
	 */
	static async asyncFrom(error: unknown): Promise<HelmError> {
		if (error instanceof Response) {
			try {
				const body: unknown = await error.json();
				if (isWpRestErrorEntry(body)) {
					return HelmError.from({
						...body,
						data: { status: error.status, ...body.data },
					});
				}
			} catch {
				// JSON parse failed — not a WP REST response.
			}
			return new HelmError(
				ErrorCode.Unknown,
				`HTTP ${error.status} ${error.statusText}`.trim(),
				{
					isSafe: false,
					data: { status: error.status },
					cause: error,
				}
			);
		}

		return HelmError.from(error);
	}

	/**
	 * Convert an unknown thrown value to a safe HelmError.
	 *
	 * Already-safe HelmErrors pass through unchanged. Unsafe errors are
	 * wrapped with the provided code/detail and the original tucked into `cause`.
	 */
	static safeFrom(error: unknown, code: string, detail: string): HelmError {
		if (HelmError.is(error) && error.isSafe) {
			return error;
		}
		return HelmError.safe(code, detail, error);
	}

	/**
	 * Create a safe, user-facing HelmError that wraps an original error as a cause.
	 *
	 * Use this at catch boundaries to replace a technical or unsafe error
	 * with a translatable message suitable for display in the UI.
	 */
	static safe(code: string, detail: string, cause?: unknown): HelmError {
		return new HelmError(code, detail, { isSafe: true, cause });
	}

	/**
	 * Type guard for HelmError instances.
	 */
	static is(error: unknown): error is HelmError {
		return error instanceof HelmError;
	}
}
