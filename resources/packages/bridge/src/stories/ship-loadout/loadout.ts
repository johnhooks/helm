import type { Fit } from '../../components/ship-loadout/performance';
import cores from '../../../../../../data/products/core.json';
import drives from '../../../../../../data/products/drive.json';
import sensors from '../../../../../../data/products/sensor.json';
import shields from '../../../../../../data/products/shield.json';
import computers from '../../../../../../data/products/nav.json';

export const catalog = {
	drive: drives.items,
	core: cores.items,
	shield: shields.items,
	nav: computers.items,
	sensor: sensors.items,
};
export type Slot = keyof typeof catalog;
export const slots = Object.keys(catalog) as Slot[];

function model<T extends { slug: string }>(items: T[], slug: string): T {
	const product = items.find((item) => item.slug === slug);
	if (!product) {
		throw new Error(`Missing model ${slug}`);
	}
	return product;
}

const standard = {
	nav: model(catalog.nav, 'nav_tier_1'),
	sensor: model(catalog.sensor, 'vrs_mk1'),
	core: model(catalog.core, 'epoch_s'),
	shield: model(catalog.shield, 'aegis_delta'),
	drive: model(catalog.drive, 'dr_505'),
};

export const volume = 300;

// Concept fits on a common Pioneer frame. They aren't permanent ship classes.
export const presets = {
	Utility: standard,
	Scout: {
		...standard,
		core: model(catalog.core, 'epoch_r'),
		drive: model(catalog.drive, 'dr_305'),
		sensor: model(catalog.sensor, 'dsc_mk1'),
		nav: model(catalog.nav, 'nav_tier_4'),
	},
	Courier: {
		...standard,
		core: model(catalog.core, 'epoch_r'),
		drive: model(catalog.drive, 'dr_705'),
		shield: model(catalog.shield, 'aegis_alpha'),
		nav: model(catalog.nav, 'nav_tier_2'),
	},
	Survey: {
		drive: model(catalog.drive, 'dr_305'),
		core: model(catalog.core, 'epoch_e'),
		shield: model(catalog.shield, 'aegis_eta'),
		nav: model(catalog.nav, 'nav_tier_5'),
		sensor: model(catalog.sensor, 'dsc_mk1'),
	},
	Hauler: {
		...standard,
		core: model(catalog.core, 'epoch_e'),
		drive: model(catalog.drive, 'dr_305'),
		shield: model(catalog.shield, 'aegis_alpha'),
		sensor: model(catalog.sensor, 'acu_mk1'),
	},
} satisfies Record<string, Fit>;
export type Profile = keyof typeof presets;
export const profiles = Object.keys(presets) as Profile[];
