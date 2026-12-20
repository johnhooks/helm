import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { ErrorCode, HelmError } from '@helm/errors';
import { LinkRel } from '@helm/types';
import type { ApiNodeResponse } from '@helm/types';
import { fetchPages } from './fetch-pages';

/**
 * Fetch all nodes (with embedded stars) from the REST API.
 *
 * Uses `parse: false` to access pagination headers, then parses JSON manually.
 * Pages are fetched sequentially to avoid hammering the server.
 *
 * @internal
 */
export async function fetchAllNodes(
	visibility?: 'hidden'
): Promise<ApiNodeResponse[]> {
	const filter = visibility ? '&visibility=' + visibility : '';
	try {
		const allNodes = await fetchPages<ApiNodeResponse>(
			(page, perPage) =>
				`/helm/v1/nodes?_embed=${LinkRel.Stars}&per_page=${perPage}&page=${page}${filter}`
		);
		if (
			visibility &&
			allNodes.some((node) => node.visibility !== visibility)
		) {
			throw new Error(
				'Unexpected visibility in private navigation data.'
			);
		}
		return allNodes;
	} catch (error) {
		throw HelmError.safe(
			ErrorCode.CacheFetchFailed,
			__('Failed to fetch node data from the server.', 'helm'),
			await HelmError.asyncFrom(error)
		);
	}
}

/**
 * Fetch missing endpoints and their stars in a single request.
 *
 * @internal
 */
export async function fetchNodesByIds(
	ids: number[]
): Promise<ApiNodeResponse[]> {
	const uniqueIds = [...new Set(ids)];
	if (uniqueIds.length === 0) {
		return [];
	}

	try {
		const include = uniqueIds.join(',');
		return await apiFetch<ApiNodeResponse[]>({
			path: `/helm/v1/nodes?include=${include}&_embed=${LinkRel.Stars}`,
		});
	} catch (error) {
		throw HelmError.safe(
			ErrorCode.CacheFetchFailed,
			__('Failed to fetch node data from the server.', 'helm'),
			await HelmError.asyncFrom(error)
		);
	}
}
