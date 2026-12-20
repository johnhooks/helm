import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { ErrorCode, HelmError } from '@helm/errors';
import type { UserEdge } from '@helm/types';
import { fetchPages } from './fetch-pages';

export interface EdgeFreshness {
	count: number;
	lastDiscovered: string;
}

export interface FetchedEdgesByIdsResult {
	edges: UserEdge[];
	freshness: EdgeFreshness;
}

/**
 * Fetch freshness metadata for the authenticated user's discovered edges.
 *
 * @internal
 */
export async function fetchEdgeFreshness(): Promise<EdgeFreshness> {
	try {
		const response = await apiFetch({
			path: '/helm/v1/edges?per_page=1&page=1',
			method: 'HEAD',
			parse: false,
		});

		return {
			count: Number(response.headers.get('X-WP-Total') ?? 0),
			lastDiscovered:
				response.headers.get('X-Helm-Edge-Last-Discovered') ?? '',
		};
	} catch (error) {
		throw HelmError.safe(
			ErrorCode.CacheFetchFailed,
			__('Failed to fetch edge freshness from the server.', 'helm'),
			await HelmError.asyncFrom(error)
		);
	}
}

/**
 * Fetch all discovered user edges from the REST API.
 *
 * Uses `parse: false` to access pagination headers, then parses JSON manually.
 * Pages are fetched sequentially to avoid hammering the server.
 *
 * @internal
 */
export async function fetchAllEdges(): Promise<UserEdge[]> {
	try {
		return await fetchPages<UserEdge>(
			(page, perPage) => `/helm/v1/edges?per_page=${perPage}&page=${page}`
		);
	} catch (error) {
		throw HelmError.safe(
			ErrorCode.CacheFetchFailed,
			__('Failed to fetch edge data from the server.', 'helm'),
			await HelmError.asyncFrom(error)
		);
	}
}

/**
 * Fetch a specific set of discovered user edges from the REST API.
 *
 * @internal
 */
export async function fetchEdgesByIds(
	ids: number[]
): Promise<FetchedEdgesByIdsResult> {
	const uniqueIds = [...new Set(ids)];
	if (uniqueIds.length === 0) {
		return {
			edges: [],
			freshness: {
				count: 0,
				lastDiscovered: '',
			},
		};
	}

	try {
		const response = await apiFetch({
			path: `/helm/v1/edges?include=${uniqueIds.join(',')}`,
			parse: false as const,
		});

		return {
			edges: (await response.json()) as UserEdge[],
			freshness: {
				count: Number(response.headers.get('X-WP-Total') ?? 0),
				lastDiscovered:
					response.headers.get('X-Helm-Edge-Last-Discovered') ?? '',
			},
		};
	} catch (error) {
		throw HelmError.safe(
			ErrorCode.CacheFetchFailed,
			__('Failed to fetch edge data from the server.', 'helm'),
			await HelmError.asyncFrom(error)
		);
	}
}

export function getLastDiscoveredFromEdges(edges: UserEdge[]): string {
	return edges.reduce(
		(latest, edge) =>
			edge.discovered_at > latest ? edge.discovered_at : latest,
		''
	);
}
