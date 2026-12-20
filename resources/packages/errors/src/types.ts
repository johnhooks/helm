import type { HelmError } from './helm-error';

export interface WpRestErrorEntry {
	code: string;
	message: string;
	data?: { status?: number; [key: string]: unknown } | null;
}

/**
 * Shape WordPress REST API returns for WP_Error responses.
 */
export interface WpRestErrorResponse extends WpRestErrorEntry {
	additional_errors?: WpRestErrorEntry[];
}

export interface HelmErrorOptions {
	data?: Record<string, unknown>;
	causes?: HelmError[];
	cause?: unknown;
	isSafe?: boolean;
}
