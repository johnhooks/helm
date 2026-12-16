export const variants = {
	drive: ['dr_305', 'dr_505', 'dr_705'],
	core: ['epoch_e', 'epoch_s', 'epoch_r'],
	shield: ['aegis_alpha', 'aegis_delta', 'aegis_eta'],
	nav: ['nav_tier_1', 'nav_tier_2', 'nav_tier_3', 'nav_tier_4', 'nav_tier_5'],
	sensor: ['acu_mk1', 'vrs_mk1', 'dsc_mk1'],
};
export type PioneerMount = keyof typeof variants;
export const mounts = Object.keys(variants) as PioneerMount[];

export function supports(mount: PioneerMount, slug: string) {
	return variants[mount].includes(slug);
}
