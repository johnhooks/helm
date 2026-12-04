import apiFetch from '@wordpress/api-fetch';

export interface ShipCargoItem {
	inventory_id: number;
	label: string;
	quantity: number;
	life: number | null;
}

export function fetchShipCargo(
	shipId: number,
	signal?: AbortSignal
): Promise<ShipCargoItem[]> {
	return apiFetch({ path: `/helm/v1/ships/${shipId}/cargo-items`, signal });
}
