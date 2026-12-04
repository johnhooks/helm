import apiFetch from '@wordpress/api-fetch';
import type { SystemExploration, SystemScanPreview } from './contracts';
import type { DraftAction } from './store/types';

export function fetchSystemExploration(
	shipId: number,
	nodeId: number,
	signal?: AbortSignal
): Promise<SystemExploration> {
	return apiFetch<SystemExploration>({
		path: `/helm/v1/ships/${shipId}/exploration?node_id=${nodeId}`,
		signal,
	});
}

export function fetchSystemScanPreview(
	shipId: number,
	params: DraftAction<'survey'>['params'],
	signal?: AbortSignal
): Promise<SystemScanPreview> {
	const query = new URLSearchParams({
		node_id: String(params.node_id),
		focus: params.focus ?? 'survey',
	});
	return apiFetch<SystemScanPreview>({
		path: `/helm/v1/ships/${shipId}/actions/system-scan-preview?${query}`,
		signal,
	});
}
