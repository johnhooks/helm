import apiFetch from '@wordpress/api-fetch';
import { ErrorCode, HelmError } from '@helm/errors';
import type { Product, ShipState, SystemComponent } from '@helm/types';
import { getSystemSlots } from './store/utils';

export type FittedItem = SystemComponent & {
	product: Product;
};
export type Spare = Omit<FittedItem, 'slot'> & { slot: null };
export interface LoadoutSnapshot {
	ship: ShipState;
	revision: string;
	volume: number;
	cargo_used: number;
	fitted: FittedItem[];
	spares: Spare[];
}

function validateModel(product: Product) {
	if (
		!product ||
		!Number.isInteger(product.id) ||
		product.id <= 0 ||
		!product.label ||
		!product.slug ||
		!Number.isFinite(product.footprint) ||
		product.footprint < 0
	) {
		throw new HelmError(ErrorCode.ShipsInvalidResponse, 'Invalid product');
	}
	const fields: Record<string, (keyof Product)[]> = {
		core: ['rate', 'mult_a'],
		drive: ['range', 'mult_b', 'mult_c'],
		sensor: ['range', 'chance'],
		shield: ['rate', 'capacity'],
		nav: ['mult_a', 'mult_b'],
	};
	if (fields[product.type]?.some((key) => !Number.isFinite(product[key]))) {
		throw new HelmError(
			ErrorCode.ShipsInvalidResponse,
			'Incomplete product'
		);
	}
}

export function checkLoadout(shipId: number, snapshot: LoadoutSnapshot) {
	if (
		snapshot?.ship?.id !== shipId ||
		!['normal', 'efficiency', 'overdrive'].includes(
			snapshot.ship.power_mode
		) ||
		!Number.isFinite(Date.parse(snapshot.ship.updated_at)) ||
		(snapshot.ship.current_action_id !== null &&
			!Number.isInteger(snapshot.ship.current_action_id)) ||
		!Number.isFinite(snapshot.ship.power_max) ||
		!Number.isFinite(snapshot.ship.shields_max) ||
		typeof snapshot.revision !== 'string' ||
		!/^[a-f0-9]{64}$/.test(snapshot.revision) ||
		!Array.isArray(snapshot.fitted) ||
		!Array.isArray(snapshot.spares) ||
		!Number.isFinite(snapshot.volume) ||
		snapshot.volume <= 0 ||
		!Number.isFinite(snapshot.cargo_used) ||
		snapshot.cargo_used < 0
	) {
		throw new HelmError(
			ErrorCode.ShipsInvalidResponse,
			'Invalid ship loadout'
		);
	}
	const required = getSystemSlots(snapshot.fitted);
	const items = [...snapshot.fitted, ...snapshot.spares];
	const ids = new Set<number>();
	for (const item of items) {
		validateModel(item.product);
		if (
			!Number.isInteger(item.id) ||
			item.id <= 0 ||
			ids.has(item.id) ||
			item.product.id !== item.product_id ||
			!Number.isFinite(item.condition)
		) {
			throw new HelmError(
				ErrorCode.ShipsInvalidResponse,
				'Invalid component'
			);
		}
		ids.add(item.id);
	}
	if (
		snapshot.fitted.some(
			(item) =>
				!item.slot ||
				(!Object.hasOwn(required, item.slot) &&
					!/^equip_[123]$/.test(item.slot)) ||
				(Object.hasOwn(required, item.slot) &&
					item.product.type !== item.slot)
		) ||
		new Set(snapshot.fitted.map((item) => item.slot)).size !==
			snapshot.fitted.length ||
		snapshot.spares.some(
			(item) =>
				item.slot !== null ||
				!Object.hasOwn(required, item.product.type)
		)
	) {
		throw new HelmError(
			ErrorCode.ShipsInvalidResponse,
			'Invalid slot assignment'
		);
	}
	return snapshot;
}

export async function fetchLoadout(shipId: number, signal: AbortSignal) {
	const result = await apiFetch<LoadoutSnapshot>({
		path: `/helm/v1/ships/${shipId}/loadout`,
		signal,
	});
	return checkLoadout(shipId, result);
}

export async function swapComponent(
	before: LoadoutSnapshot,
	slot: string,
	replacement: Spare,
	signal: AbortSignal
) {
	const shipId = before.ship.id;
	const result = checkLoadout(
		shipId,
		await apiFetch<LoadoutSnapshot>({
			method: 'POST',
			signal,
			path: `/helm/v1/ships/${shipId}/loadout`,
			data: {
				slot,
				revision: before.revision,
				inventory_id: replacement.id,
			},
		})
	);
	const installed = result.fitted.find((item) => item.slot === slot);
	const removed = before.fitted.find((item) => item.slot === slot);
	if (
		!installed ||
		installed.product_id !== replacement.product_id ||
		installed.id !== replacement.id ||
		!result.spares.some((item) => item.id === removed?.id) ||
		result.revision === before.revision
	) {
		throw new HelmError(
			ErrorCode.ShipsInvalidResponse,
			'Swap could not be confirmed'
		);
	}
	return result;
}
