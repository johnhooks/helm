import type { Product, SystemStats } from '@helm/types';

type Component = Partial<Product> & {
	life?: number | null;
	condition?: number;
};

/**
 * Raw stats shared by the bridge and the candidate fit before applying power.
 */
export function systemStats({
	core,
	drive,
	sensor,
}: Record<'core' | 'drive' | 'sensor', Component>): SystemStats {
	return {
		engineering: {
			outputMult: core.mult_a ?? 1,
			rechargeRate: core.rate ?? 0,
			coreLife: core.life ?? 0,
			condition: (core.condition ?? 1) * 100,
		},
		navigation: {
			range: drive.range ?? drive.sustain ?? 0,
			speed: (drive.mult_c ?? 0) * 24,
			draw: drive.mult_b ?? 0,
			condition: (drive.condition ?? 1) * 100,
		},
		sensors: {
			range: sensor.range ?? sensor.sustain ?? 0,
			discovery: (sensor.chance ?? 0) * 100,
			scanDuration: sensor.mult_a ?? 0,
			condition: (sensor.condition ?? 1) * 100,
		},
	};
}
