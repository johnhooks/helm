import { systemStats } from '@helm/ships';
import {
	calculateSystemReadouts,
	POWER_MODES,
	normalizePowerMode,
} from '@helm/formulas';
import type { Product, SystemSlots } from '@helm/types';

export type Slot = keyof SystemSlots;
export const slots: Slot[] = ['drive', 'core', 'shield', 'nav', 'sensor'];
export type Part = Pick<Product, 'label' | 'slug' | 'footprint' | 'type'> &
	Partial<Product> & {
		inventoryId?: number;
		life?: number | null;
		condition?: number;
	};
export type Fit = Record<Slot, Part>;

export function partKey(part: Part) {
	return part.inventoryId === undefined
		? part.slug
		: String(part.inventoryId);
}

export function readouts(
	fit: Fit,
	mode: string,
	volume: number,
	equipment: number
) {
	const { core, sensor, shield, nav } = fit;
	const effective = calculateSystemReadouts(systemStats(fit), mode);
	return {
		drivePerformance: effective.drivePerformance,
		speed: effective.speed,
		jump: effective.driveRange,
		sensors: effective.sensorRange,
		accuracy: (sensor.chance ?? 0) * 100,
		skill: (nav.mult_a ?? 0) * 100,
		efficiency: (nav.mult_b ?? 0) * 100,
		shields: shield.capacity ?? 0,
		recovery: shield.rate ?? 0,
		recharge:
			(core.rate ?? 0) * POWER_MODES[normalizePowerMode(mode)].regen,
		cargo:
			volume -
			equipment -
			slots.reduce((sum, key) => sum + fit[key].footprint, 0),
	};
}
