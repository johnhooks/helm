export interface ScanRoutePreview {
	distance_ly: number;
	retained_work: number;
	work_per_hour: number;
	initial_power: number;
	maximum_power: number;
	initial_draw: number;
	recharge_per_hour: number;
	stop_after_seconds: number | null;
	points: Array<{
		hours: number;
		power: number;
		chance: number;
		draw: number;
	}>;
}
import apiFetch from '@wordpress/api-fetch';
import type { DraftAction } from '../store/types';

export function fetchScanPreview(
	shipId: number,
	params: DraftAction<'scan_route'>['params'],
	signal?: AbortSignal
): Promise<ScanRoutePreview> {
	const query = new URLSearchParams({
		source_node_id: String(params.source_node_id),
		target_node_id: String(params.target_node_id),
		intensity: params.intensity ?? 'normal',
	});
	return apiFetch<ScanRoutePreview>({
		path: `/helm/v1/ships/${shipId}/actions/scan-preview?${query}`,
		signal,
	});
}
